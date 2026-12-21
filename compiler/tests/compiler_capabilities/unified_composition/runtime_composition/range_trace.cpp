// Diagnostic link only. Report actual copy distances or perturb allocation spacing.
// Keep production code, logical capacity, and the timed driver unchanged.
#include <cstdint>
#include <cstdio>
#include <cstddef>
#ifdef PAD_SOURCE
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t n) {
    return __real__Znwm(n == 4097 ? n + 16 : n);
}
#else
extern "C" void* __real_memmove(void*, const void*, size_t);
extern "C" void* __wrap_memmove(void* dst, const void* src, size_t n) {
    static unsigned seen;
    if (n == 4097 && seen++ < 3)
        std::fprintf(stderr, "4097-byte memmove distance modulo 4096 = %zu\n", (uintptr_t(dst)-uintptr_t(src))%4096);
    return __real_memmove(dst, src, n);
}
#endif
