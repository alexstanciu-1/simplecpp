// The installed builder has no C++ copy constructor dependency. Intercept
// the two exact, consecutive live-range acquisitions in rollback() instead.
#include <scpp/exception.hpp>
#include <cstddef>

extern "C" void* __real__Znwm(std::size_t);
extern "C" void* __wrap__Znwm(std::size_t bytes) {
    static bool first = false, injected = false;
    // The separate take case fails its 613-byte snapshot plus terminator.
    if (!injected && (bytes == 614 || (first && bytes == 7 * sizeof(scpp::string)))) {
        injected = true;
        scpp::throw_exception(scpp::exception(scpp::string("injected", 8)));
    }
    first = bytes == 613;
    return __real__Znwm(bytes);
}
