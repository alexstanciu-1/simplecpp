// Research driver for LLVM 18. A compile worker owns its target machine across requests.
// Each ORC generation has a separate symbol namespace and owns no live application state.
#include <llvm/ExecutionEngine/Orc/LLJIT.h>
#include <llvm/IR/LegacyPassManager.h>
#include <llvm/IR/Verifier.h>
#include <llvm/IRReader/IRReader.h>
#include <llvm/MC/TargetRegistry.h>
#include <llvm/Passes/PassBuilder.h>
#include <llvm/Target/TargetMachine.h>
#include <llvm/TargetParser/Host.h>
#include <llvm/Support/SourceMgr.h>
#include <llvm/Support/TargetSelect.h>
#include <iostream>
#include <sstream>

using namespace llvm;

static int compileWorker() {
    const auto triple = sys::getDefaultTargetTriple();
    std::string error;
    const auto *target = TargetRegistry::lookupTarget(triple, error);
    if (!target) { errs() << error; return 1; }
    std::unique_ptr<TargetMachine> machine(target->createTargetMachine(
        triple, "x86-64", "", TargetOptions{}, Reloc::PIC_));
    std::cout << "ready" << std::endl;
    std::string line, input, output;
    while (std::getline(std::cin, line)) {
        std::istringstream request(line);
        if (!(request >> input >> output)) return 1;
        LLVMContext context;
        SMDiagnostic diagnostic;
        auto mod = parseIRFile(input, diagnostic, context);
        if (!mod || verifyModule(*mod, &errs())) {
            std::cout << "invalid" << std::endl;
            continue;
        }
        mod->setTargetTriple(triple);
        mod->setDataLayout(machine->createDataLayout());
        LoopAnalysisManager loops;
        FunctionAnalysisManager functions;
        CGSCCAnalysisManager callGraph;
        ModuleAnalysisManager modules;
        PassBuilder builder(machine.get());
        builder.registerModuleAnalyses(modules);
        builder.registerCGSCCAnalyses(callGraph);
        builder.registerFunctionAnalyses(functions);
        builder.registerLoopAnalyses(loops);
        builder.crossRegisterProxies(loops, functions, callGraph, modules);
        auto pipeline = builder.buildPerModuleDefaultPipeline(OptimizationLevel::O2);
        pipeline.run(*mod, modules);
        std::error_code ec;
        raw_fd_ostream obj(output, ec);
        legacy::PassManager codegen;
        if (ec || machine->addPassesToEmitFile(codegen, obj, nullptr, CodeGenFileType::ObjectFile)) return 1;
        codegen.run(*mod);
        obj.close();
        if (obj.has_error()) return 1;
        std::cout << "ok" << std::endl;
    }
    return 0;
}

static int executor() {
    ExitOnError check;
    auto jit = check(orc::LLJITBuilder().create());
    unsigned revision = 0;
    orc::JITDylib *active = nullptr;
    using Entry = uint64_t (*)(uint64_t);
    Entry entry = nullptr;
    std::string line;
    std::cout << "ready" << std::endl;
    while (std::getline(std::cin, line)) {
        std::istringstream request(line);
        std::string command, object;
        uint64_t iterations;
        if (!(request >> command >> iterations)) return 1;
        if (command == "load") {
            auto &candidate = check(jit->createJITDylib("generation" + std::to_string(++revision)));
            while (request >> object)
                check(jit->addObjectFile(candidate, check(errorOrToExpected(MemoryBuffer::getFile(object)))));
            auto symbol = jit->lookup(candidate, "invoice_batch");
            if (!symbol) {
                consumeError(symbol.takeError());
                check(jit->getExecutionSession().removeJITDylib(candidate));
                std::cout << "invalid" << std::endl;
                continue;
            }
            entry = symbol->toPtr<Entry>();
            if (active) check(jit->getExecutionSession().removeJITDylib(*active));
            active = &candidate;
        } else if (command != "run" || !entry) return 1;
        std::cout << entry(iterations) << std::endl;
    }
    return 0;
}

int main(int argc, char **argv) {
    InitializeNativeTarget();
    InitializeNativeTargetAsmPrinter();
    if (argc != 2) return 1;
    return std::string(argv[1]) == "compile" ? compileWorker() : executor();
}
