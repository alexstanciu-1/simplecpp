#include "batch.hpp"
#include <atomic>
#include <chrono>
#include <thread>
#include <llvm/IR/LegacyPassManager.h>
#include <llvm/IR/Verifier.h>
#include <llvm/IRReader/IRReader.h>
#include <llvm/MC/TargetRegistry.h>
#include <llvm/Passes/PassBuilder.h>
#include <llvm/Support/SourceMgr.h>
#include <llvm/Support/TargetSelect.h>
#include <llvm/Target/TargetMachine.h>

namespace scpp::llvm_backend {
using namespace llvm;
using Clock = std::chrono::steady_clock;
static constexpr auto triple = "x86_64-pc-linux-gnu";

static double elapsed(Clock::time_point start) {
    return std::chrono::duration<double, std::milli>(Clock::now() - start).count();
}

static bool emit(TargetMachine& machine, const Options& options, const Unit& job, Result& result) {
    unsigned level = options.level;
    auto start = Clock::now();
    raw_string_ostream log(result.diagnostic);
    LLVMContext context;
    SMDiagnostic error;
    auto unit = parseIRFile(job.input, error, context);
    if (!unit) {
        error.print("scpp-llvm", log);
        return false;
    }
    if ((!unit->getTargetTriple().empty() && unit->getTargetTriple() != triple) ||
        (!unit->getDataLayoutStr().empty() && unit->getDataLayout() != machine.createDataLayout())) {
        log << "incompatible LLVM target or data layout";
        return false;
    }
    unit->setTargetTriple(triple);
    unit->setDataLayout(machine.createDataLayout());
    unit->setPICLevel(PICLevel::BigPIC);
    if (options.pie) unit->setPIELevel(PIELevel::Large);
    if (verifyModule(*unit, &log)) return false;
    result.parse_ms = elapsed(start);
    start = Clock::now();
    LoopAnalysisManager loops;
    FunctionAnalysisManager functions;
    CGSCCAnalysisManager scc;
    ModuleAnalysisManager modules;
    PipelineTuningOptions tuning;
    tuning.LoopVectorization = tuning.SLPVectorization = level >= 2;
    PassBuilder passes(&machine, tuning);
    passes.registerModuleAnalyses(modules);
    passes.registerCGSCCAnalyses(scc);
    passes.registerFunctionAnalyses(functions);
    passes.registerLoopAnalyses(loops);
    passes.crossRegisterProxies(loops, functions, scc, modules);
    const OptimizationLevel levels[] = {OptimizationLevel::O0, OptimizationLevel::O1,
                                        OptimizationLevel::O2, OptimizationLevel::O3};
    auto pipeline = level ? passes.buildPerModuleDefaultPipeline(levels[level])
                          : passes.buildO0DefaultPipeline(levels[0]);
    pipeline.run(*unit, modules);
    if (verifyModule(*unit, &log)) return false;
    result.optimize_ms = elapsed(start);
    start = Clock::now();
    std::error_code ec;
    raw_fd_ostream stream(job.output, ec);
    if (ec) {
        log << ec.message();
        return false;
    }
    legacy::PassManager codegen;
    if (machine.addPassesToEmitFile(codegen, stream, nullptr, CodeGenFileType::ObjectFile)) {
        log << "unsupported object emission";
        return false;
    }
    codegen.run(*unit);
    stream.close();
    if (stream.has_error()) {
        log << stream.error().message();
        stream.clear_error();
        return false;
    }
    result.codegen_ms = elapsed(start);
    return true;
}

std::vector<Result> compile(const Options& options, const std::vector<Unit>& jobs) {
    if (!options.lanes || options.lanes > 256 || options.level > 3 || jobs.empty())
        throw std::invalid_argument("invalid LLVM batch options");
    InitializeNativeTarget();
    InitializeNativeTargetAsmPrinter();
    InitializeNativeTargetAsmParser();
    std::string error;
    auto* target = TargetRegistry::lookupTarget(triple, error);
    if (!target) throw std::runtime_error(error);
    std::vector<Result> results(jobs.size());
    std::atomic<size_t> next{0};
    std::atomic<bool> stop{false};
    auto lane = [&] {
        TargetOptions flags;
        flags.FunctionSections = options.functions;
        flags.DataSections = options.data;
        const CodeGenOptLevel levels[] = {CodeGenOptLevel::None, CodeGenOptLevel::Less,
                                         CodeGenOptLevel::Default, CodeGenOptLevel::Aggressive};
        std::unique_ptr<TargetMachine> machine(target->createTargetMachine(triple, "x86-64", "", flags,
            Reloc::PIC_, std::nullopt, levels[options.level]));
        while (!stop.load()) {
            auto i = next.fetch_add(1);
            if (i >= jobs.size()) break;
            auto& result = results[i];
            if (!machine) result.diagnostic = "cannot create target machine";
            if (machine && emit(*machine, options, jobs[i], result)) result.status = "ok";
            else {
                result.status = "error";
                stop.store(true);
            }
        }
    };
    std::vector<std::jthread> threads;
    for (size_t i = 1; i < std::min<size_t>(options.lanes, jobs.size()); ++i) threads.emplace_back(lane);
    lane();
    threads.clear();
    return results;
}
}
