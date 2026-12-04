// Linux experiment: single-threaded ORC loader. Fork each CLI invocation after
// loading, so application mutations and exits are private to the child process.
#include <llvm/ExecutionEngine/Orc/ExecutionUtils.h>
#include <llvm/ExecutionEngine/Orc/LLJIT.h>
#include <llvm/Support/TargetSelect.h>
#include <sys/wait.h>
#include <unistd.h>
#include <cstdio>
#include <fstream>
#include <iostream>
#include <sstream>
using namespace llvm;

int main() {
    InitializeNativeTarget();
    InitializeNativeTargetAsmPrinter();
    ExitOnError check;
    auto jit = check(orc::LLJITBuilder().create());
    auto &runtime = jit->getMainJITDylib();
    runtime.addGenerator(check(orc::DynamicLibrarySearchGenerator::GetForCurrentProcess(
        jit->getDataLayout().getGlobalPrefix())));
    orc::JITDylib *active = nullptr;
    using Entry = int (*)(int,char **);
    Entry entry = nullptr;
    unsigned revision = 0;
    std::string line;
    std::cout << "ready" << std::endl;
    while (std::getline(std::cin,line)) {
        std::istringstream input(line);
        std::string command, filename;
        input >> command >> filename;
        if (command == "load") {
            std::ifstream objects(filename);
            if (!objects) return 1;
            auto &candidate = check(jit->createJITDylib(std::to_string(++revision)));
            candidate.addToLinkOrder(runtime);
            std::string path;
            while (std::getline(objects,path))
                check(jit->addObjectFile(candidate,check(errorOrToExpected(MemoryBuffer::getFile(path)))));
            auto symbol = jit->lookup(candidate, "main");
            if (!symbol) {
                logAllUnhandledErrors(symbol.takeError(),errs());
                check(jit->getExecutionSession().removeJITDylib(candidate));
                std::cout << "invalid" << std::endl;
                continue;
            }
            entry = symbol->toPtr<Entry>();
            if (active) check(jit->getExecutionSession().removeJITDylib(*active));
            active = &candidate;
            std::cout << "loaded" << std::endl;
        } else if (command == "run" && entry) {
            std::vector<std::string> args{"invoice"};
            std::string arg;
            while (input >> arg) args.push_back(arg);
            std::vector<char*> argv;
            for (auto &a : args) argv.push_back(a.data());
            argv.push_back(nullptr);
            auto child = fork();
            if (child == 0) {
                if (!std::freopen(filename.c_str(),"w",stdout)) _exit(125);
                int status=entry(static_cast<int>(args.size()),argv.data());
                std::fflush(stdout);
                _exit(status);
            }
            int status;
            if (child < 0 || waitpid(child,&status,0) != child) return 1;
            std::cout << (WIFEXITED(status) ? WEXITSTATUS(status) : 128+WTERMSIG(status)) << std::endl;
        } else return 1;
    }
}
