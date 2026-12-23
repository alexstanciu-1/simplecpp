// Intercept only emitted native calls, so the trace includes actual field retirement.
#include <scpp/exception.hpp>
#include <scpp/output.hpp>
#include <cstdlib>

extern "C" void __real__ZN4scpp16json_pull_readerC1Ev(void*);
extern "C" void __real__ZN4scpp16json_pull_readerD1Ev(void*);
extern "C" void __wrap__ZN4scpp16json_pull_readerC1Ev(void* p) {
    static int attempts;
    const auto stop = std::getenv("FAIL_AT");
    if (stop && ++attempts == std::atoi(stop))
        scpp::throw_exception(scpp::exception(scpp::string("injected", 8)));
    __real__ZN4scpp16json_pull_readerC1Ev(p);
}
extern "C" void __wrap__ZN4scpp16json_pull_readerD1Ev(void* p) {
    scpp::echo_bytes("-", 1);
    __real__ZN4scpp16json_pull_readerD1Ev(p);
}
