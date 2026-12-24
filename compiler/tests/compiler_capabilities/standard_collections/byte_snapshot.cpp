#include <scpp/exception.hpp>
#include <cstddef>

// Fail the first 613-byte snapshot's fresh allocation, including its terminator.
extern "C" void* __real__Znwm(std::size_t);
extern "C" void* __wrap__Znwm(std::size_t bytes) {
    static bool injected = false;
    if (bytes == 614 && !injected) {
        injected = true;
        scpp::throw_exception(scpp::exception(scpp::string("injected", 8)));
    }
    return __real__Znwm(bytes);
}
