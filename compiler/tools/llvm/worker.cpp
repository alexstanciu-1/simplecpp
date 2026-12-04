// One LLVM target machine per worker, one context per published module.
#include <llvm-c/Analysis.h>
#include <llvm-c/Core.h>
#include <llvm-c/IRReader.h>
#include <llvm-c/TargetMachine.h>
#include <llvm-c/Transforms/PassBuilder.h>
#include <iostream>
#include <string>

static bool compile(LLVMTargetMachineRef machine, LLVMTargetDataRef layout, const char* triple,
                    const char* pipeline, const std::string& input, const std::string& output) {
    LLVMContextRef context = LLVMContextCreate();
    LLVMMemoryBufferRef bytes = nullptr;
    LLVMModuleRef module = nullptr;
    char* message = nullptr;
    bool ok = !LLVMCreateMemoryBufferWithContentsOfFile(input.c_str(), &bytes, &message);
    if (ok) ok = !LLVMParseIRInContext(context, bytes, &module, &message);
    if (ok) {
        LLVMSetTarget(module, triple);
        LLVMSetModuleDataLayout(module, layout);
        ok = !LLVMVerifyModule(module, LLVMReturnStatusAction, &message);
        if (ok) {
            LLVMDisposeMessage(message);
            message = nullptr;
            auto options = LLVMCreatePassBuilderOptions();
            if (auto error = LLVMRunPasses(module, pipeline, machine, options)) {
                auto detail = LLVMGetErrorMessage(error);
                std::cerr << detail << '\n';
                LLVMDisposeErrorMessage(detail);
                ok = false;
            }
            LLVMDisposePassBuilderOptions(options);
        }
    }
    if (ok) ok = !LLVMTargetMachineEmitToFile(machine, module, output.c_str(), LLVMObjectFile, &message);
    if (message) {
        if (!ok) std::cerr << message << '\n';
        LLVMDisposeMessage(message);
    }
    if (module) LLVMDisposeModule(module);
    LLVMContextDispose(context);
    return ok;
}

int main(int argc, char** argv) {
    if (argc != 2 || (std::string(argv[1]) != "-O2" && std::string(argv[1]) != "-O0")) return 2;
    if (LLVMInitializeNativeTarget() || LLVMInitializeNativeAsmPrinter() || LLVMInitializeNativeAsmParser()) return 1;
    auto triple = LLVMGetDefaultTargetTriple();
    LLVMTargetRef target;
    char* message = nullptr;
    if (LLVMGetTargetFromTriple(triple, &target, &message)) {
        std::cerr << message << '\n';
        LLVMDisposeMessage(message);
        LLVMDisposeMessage(triple);
        return 1;
    }
    bool optimize = std::string(argv[1]) == "-O2";
    auto machine = LLVMCreateTargetMachine(target, triple, "x86-64", "",
        optimize ? LLVMCodeGenLevelDefault : LLVMCodeGenLevelNone, LLVMRelocPIC, LLVMCodeModelDefault);
    if (!machine) return 1;
    auto layout = LLVMCreateTargetDataLayout(machine);
    std::cout << triple << std::endl;
    std::string input, output;
    while (std::getline(std::cin, input, '\0') && std::getline(std::cin, output, '\0')) {
        bool ok = compile(machine, layout, triple, optimize ? "default<O2>" : "default<O0>", input, output);
        std::cout << (ok ? "ok" : "error") << std::endl;
    }
    LLVMDisposeTargetData(layout);
    LLVMDisposeTargetMachine(machine);
    LLVMDisposeMessage(triple);
}
