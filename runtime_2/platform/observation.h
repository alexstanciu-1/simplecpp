#pragma once
#include <stdint.h>

// Internal service definitions are compiled once in the static provider.
__attribute__((visibility("hidden"))) int64_t scpp_platform_os(void)
{
#if defined(__ANDROID__)
    return 5;
#elif defined(__ENVIRONMENT_IPHONE_OS_VERSION_MIN_REQUIRED__)
    return 4;
#elif defined(__APPLE__)
    return 3;
#elif defined(_WIN32)
    return 2;
#elif defined(__linux__)
    return 1;
#else
    return 0;
#endif
}

__attribute__((visibility("hidden"))) int64_t scpp_platform_architecture(void)
{
#if defined(__aarch64__) || defined(_M_ARM64)
    return 2;
#elif defined(__x86_64__) || defined(_M_X64)
    return 1;
#else
    return 0;
#endif
}

_Static_assert(_Generic(&scpp_platform_os, int64_t (*)(void): 1, default: 0), "OS observation ABI");
_Static_assert(_Generic(&scpp_platform_architecture, int64_t (*)(void): 1, default: 0), "CPU observation ABI");
