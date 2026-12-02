// Diagnostic link only, kept out of the timed binaries. GNU ld --wrap counts
// the scalar allocation calls emitted by the benchmark and vector_storage.
#include <cstddef>
#include <cstdio>
static std::size_t ordinary, aligned, bytes;
extern "C" void* __real__Znwm(std::size_t);
extern "C" void* __real__ZnwmSt11align_val_t(std::size_t, std::size_t);
extern "C" void* __wrap__Znwm(std::size_t n) {
    ++ordinary;
    bytes += n;
    return __real__Znwm(n);
}
extern "C" void* __wrap__ZnwmSt11align_val_t(std::size_t n, std::size_t a) {
    ++aligned;
    bytes += n;
    return __real__ZnwmSt11align_val_t(n,a);
}
[[gnu::destructor]] static void report() {
    std::fprintf(stderr,"ordinary=%zu aligned=%zu bytes=%zu\n",ordinary,aligned,bytes);
}
