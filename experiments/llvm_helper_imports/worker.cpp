// LLVM 18 experiment. One target machine per lane, one context and object per request.
#include <atomic>
#include <thread>
#include <vector>
#include <llvm/Bitcode/BitcodeReader.h>
#include <llvm/IR/LegacyPassManager.h>
#include <llvm/IR/Verifier.h>
#include <llvm/IRReader/IRReader.h>
#include <llvm/Linker/Linker.h>
#include <llvm/MC/TargetRegistry.h>
#include <llvm/Passes/PassBuilder.h>
#include <llvm/Support/SourceMgr.h>
#include <llvm/Support/TargetSelect.h>
#include <llvm/Target/TargetMachine.h>
#include <chrono>
#include <iomanip>
#include <iostream>
#include <sstream>
using namespace llvm;
using Clock = std::chrono::steady_clock;

static bool selected(StringRef name) {
    return name == "scpp_owner_value" || name == "scpp_owner_identify" ||
           name == "scpp_owner_destroy_last";
}

// Keep the ordinary native object as the sole provider of external definitions.
static int import(Module& unit, MemoryBufferRef bytes, StringRef mode) {
    auto parsed = parseBitcodeFile(bytes, unit.getContext());
    if (!parsed) {
        logAllUnhandledErrors(parsed.takeError(), errs());
        return -1;
    }
    auto helpers = std::move(*parsed);
    if (helpers->getTargetTriple() != unit.getTargetTriple() ||
        helpers->getDataLayout() != unit.getDataLayout()) return -1;
    int count = 0;
    for (auto& f : *helpers) {
        if (f.isDeclaration() || !f.hasExternalLinkage()) continue;
        auto* caller = unit.getFunction(f.getName());
        bool fast = caller && caller->hasAvailableExternallyLinkage() &&
                    f.getName().starts_with("scpp_owner_");
        auto name = f.getName();
        bool replacement = mode == "native" && (fast || name == "scpp_owner_retain_shared" ||
            name == "scpp_owner_lock" || name == "scpp_owner_retain_weak" ||
            name == "scpp_owner_drop_weak" || name == "scpp_owner_drop_shared" ||
            name == "scpp_owner_require" || name == "scpp_owner_require_callable" ||
            name == "scpp_owner_method" || name == "scpp_owner_replace_shared" ||
            name == "scpp_owner_replace_weak" || name == "scpp_owner_take");
        bool extra = mode == "unique" && name == "scpp_owner_drop_unique";
        if (!caller || caller->use_empty() || !(selected(name) || replacement || extra)) {
            f.deleteBody();
            continue;
        }
        if (caller->getFunctionType() != f.getFunctionType() ||
            caller->getCallingConv() != f.getCallingConv() ||
            (!caller->isDeclaration() && !fast)) return -1;
        if (fast) caller->deleteBody();
        f.setLinkage(GlobalValue::AvailableExternallyLinkage);
        ++count;
    }
    if (count && Linker::linkModules(unit, std::move(helpers), Linker::Flags::LinkOnlyNeeded)) return -1;
    return count;
}

static bool compile(TargetMachine& machine, StringRef mode, StringRef input, StringRef output,
                    MemoryBuffer* helpers, bool report = true) {
    LLVMContext context;
    SMDiagnostic diagnostic;
    auto start = Clock::now();
    auto unit = parseIRFile(input, diagnostic, context);
    if (!unit) { diagnostic.print("worker", errs()); return false; }
    if ((!unit->getTargetTriple().empty() && unit->getTargetTriple() != machine.getTargetTriple().str()) ||
        (!unit->getDataLayoutStr().empty() && unit->getDataLayout() != machine.createDataLayout())) return false;
    unit->setTargetTriple(machine.getTargetTriple().str());
    unit->setDataLayout(machine.createDataLayout());
    auto parsed = Clock::now();
    int count = 0;
    if (mode == "selected" || mode == "native" || mode == "unique") {
        if (!helpers) return false;
        count = import(*unit, helpers->getMemBufferRef(), mode);
        if (count < 0) return false;
    } else if (mode != "plain") return false;
    if (verifyModule(*unit, &errs())) return false;
    auto linked = Clock::now();
    LoopAnalysisManager loops;
    FunctionAnalysisManager functions;
    CGSCCAnalysisManager scc;
    ModuleAnalysisManager modules;
    PassBuilder passes(&machine);
    passes.registerModuleAnalyses(modules);
    passes.registerCGSCCAnalyses(scc);
    passes.registerFunctionAnalyses(functions);
    passes.registerLoopAnalyses(loops);
    passes.crossRegisterProxies(loops, functions, scc, modules);
    auto pipeline = passes.buildPerModuleDefaultPipeline(OptimizationLevel::O3);
    pipeline.run(*unit, modules);
    if (verifyModule(*unit, &errs())) return false;
    auto optimized = Clock::now();
    std::error_code error;
    raw_fd_ostream stream(output, error);
    if (error) return false;
    legacy::PassManager codegen;
    if (machine.addPassesToEmitFile(codegen, stream, nullptr, CodeGenFileType::ObjectFile)) return false;
    codegen.run(*unit);
    stream.close();
    if (stream.has_error()) return false;
    if (!report) return true;
    auto ms = [](auto a, auto b) { return std::chrono::duration<double, std::milli>(b-a).count(); };
    std::cout << count << ' ' << ms(start, parsed) << ' ' << ms(parsed, linked) << ' '
              << ms(linked, optimized) << ' ' << ms(optimized, Clock::now()) << std::endl;
    return true;
}

int main(int argc, char** argv) {
    InitializeNativeTarget();
    InitializeNativeTargetAsmPrinter();
    InitializeNativeTargetAsmParser();
    std::string error;
    const char* triple = "x86_64-pc-linux-gnu";
    auto* target = TargetRegistry::lookupTarget(triple, error);
    if (!target || argc > 3) return 1;
    auto create = [&] {
        TargetOptions options;
        options.FunctionSections = options.DataSections = true;
        return std::unique_ptr<TargetMachine>(target->createTargetMachine(triple, "x86-64", "", options,
            Reloc::PIC_, std::nullopt, CodeGenOptLevel::Aggressive));
    };
    if (argc == 3 && StringRef(argv[1]) == "--batch") {
        unsigned lanes = 0;
        if (StringRef(argv[2]).getAsInteger(10, lanes) || !lanes || lanes > 256) return 1;
        struct Job { std::string input, output; };
        std::vector<Job> jobs;
        std::string line;
        while (std::getline(std::cin, line)) {
            std::istringstream row(line);
            Job job;
            if (!(row >> std::quoted(job.input) >> std::quoted(job.output))) return 1;
            jobs.push_back(std::move(job));
        }
        if (!std::cin.eof() || jobs.empty()) return 1;
        std::atomic<size_t> next{0};
        std::atomic<bool> failed{false};
        auto lane = [&] {
            auto machine = create();
            while (!failed.load()) {
                auto i = next.fetch_add(1);
                if (i >= jobs.size()) break;
                auto& job = jobs[i];
                if (!machine || !compile(*machine, "plain", job.input, job.output, nullptr, false)) {
                    failed.store(true);
                    break;
                }
            }
        };
        std::vector<std::thread> threads;
        for (size_t i = 1; i < std::min<size_t>(lanes, jobs.size()); ++i) threads.emplace_back(lane);
        lane();
        for (auto& thread : threads) thread.join();
        return failed ? 3 : 0;
    }
    if (argc == 3) return 1;
    auto machine = create();
    if (!machine) return 1;
    std::unique_ptr<MemoryBuffer> helpers;
    if (argc == 2) {
        auto bytes = MemoryBuffer::getFile(argv[1]);
        if (!bytes) return 2;
        helpers = std::move(*bytes);
    }
    std::string mode, input, output;
    while (std::cin >> mode >> std::quoted(input) >> std::quoted(output))
        if (!compile(*machine, mode, input, output, helpers.get())) return 3;
}
