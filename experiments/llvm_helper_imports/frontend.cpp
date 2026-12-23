// Run a fresh Clang frontend on each driver-qualified cc1 command in one process.
#include <clang/Frontend/CompilerInstance.h>
#include <clang/Frontend/CompilerInvocation.h>
#include <clang/FrontendTool/Utils.h>
#include <llvm/Support/TargetSelect.h>
#include <iostream>
#include <string>
#include <vector>

int main() {
    llvm::InitializeNativeTarget();
    llvm::InitializeNativeTargetAsmPrinter();
    llvm::InitializeNativeTargetAsmParser();
    std::string field;
    while (std::getline(std::cin, field)) {
        auto n = std::stoul(field);
        std::vector<std::string> storage(n);
        std::vector<const char*> args;
        for (auto& arg : storage) {
            if (!std::getline(std::cin, arg)) return 1;
            args.push_back(arg.c_str());
        }
        clang::CompilerInstance instance;
        instance.createDiagnostics();
        if (!clang::CompilerInvocation::CreateFromArgs(instance.getInvocation(), args, instance.getDiagnostics()) ||
            !clang::ExecuteCompilerInvocation(&instance)) return 2;
        std::cout << "ok" << std::endl;
    }
}
