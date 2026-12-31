#include <stdint.h>
#include <stddef.h>

#if !defined(_WIN64) || !defined(_M_X64)
#error Expected Windows x64
#endif

#if __STDC_HOSTED__
#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#else
typedef unsigned long DWORD;
typedef struct { DWORD dwLowDateTime, dwHighDateTime; } FILETIME;
typedef union { int64_t QuadPart; } LARGE_INTEGER;
#define ERROR_INVALID_PARAMETER 87
#define ERROR_ARITHMETIC_OVERFLOW 534
#define ERROR_GEN_FAILURE 31
__declspec(dllimport) void __stdcall GetSystemTimePreciseAsFileTime(FILETIME *);
__declspec(dllimport) int __stdcall QueryPerformanceCounter(LARGE_INTEGER *);
__declspec(dllimport) int __stdcall QueryPerformanceFrequency(LARGE_INTEGER *);
__declspec(dllimport) void __stdcall Sleep(DWORD);
__declspec(dllimport) DWORD __stdcall GetLastError(void);
__declspec(dllimport) void __stdcall SetLastError(DWORD);
#endif

// The authored clock reads two signed 64-bit words. UCRT timespec has a 32-bit long.
typedef struct { int64_t seconds, nanos; } clock_sample;
_Static_assert(sizeof(clock_sample) == 16 && _Alignof(clock_sample) == 8 &&
               offsetof(clock_sample, nanos) == 8, "clock sample ABI");
_Static_assert(sizeof(FILETIME) == 8 && sizeof(LARGE_INTEGER) == 8 && sizeof(DWORD) == 4, "Win64 clocks");

static int clock_error(DWORD error)
{
    // Status 4 asks the scheduler to retry from a POSIX remainder. Windows
    // waits are non-alertable and never produce one. Preserve the native code.
    SetLastError(error);
    return !error || error == 4 ? -1 : (int)error;
}

int scpp_windows_clock_gettime(int clock, clock_sample *out)
{
    if (!out) return clock_error(ERROR_INVALID_PARAMETER);
    if (clock == 0) {
        FILETIME time;
        GetSystemTimePreciseAsFileTime(&time);
        uint64_t ticks = ((uint64_t)time.dwHighDateTime << 32) | time.dwLowDateTime;
        out->seconds = (int64_t)(ticks / 10000000) - INT64_C(11644473600);
        out->nanos = (int64_t)(ticks % 10000000) * 100;
        return 0;
    }
    if (clock != 1) return clock_error(ERROR_INVALID_PARAMETER);
    LARGE_INTEGER rate, count;
    if (!QueryPerformanceFrequency(&rate) || !QueryPerformanceCounter(&count))
        return clock_error(GetLastError());
    if (rate.QuadPart <= 0 || count.QuadPart < 0) return clock_error(ERROR_GEN_FAILURE);
    uint64_t frequency = (uint64_t)rate.QuadPart;
    uint64_t fraction = (uint64_t)count.QuadPart % frequency;
    if (fraction > UINT64_MAX / 1000000000) return clock_error(ERROR_ARITHMETIC_OVERFLOW);
    out->seconds = count.QuadPart / rate.QuadPart;
    out->nanos = (int64_t)(fraction * 1000000000 / frequency);
    return 0;
}

int scpp_windows_clock_nanosleep(int clock, int flags, const clock_sample *request, clock_sample *remaining)
{
    if (clock != 1 || flags || !request || !remaining || request->seconds < 0 ||
        request->seconds > 86400 || request->nanos < 0 || request->nanos >= 1000000000 ||
        (request->seconds == 86400 && request->nanos))
        return clock_error(ERROR_INVALID_PARAMETER);
    int64_t duration = request->seconds * 1000000000 + request->nanos;
    if (!duration) return 0;
    clock_sample start, now;
    int status = scpp_windows_clock_gettime(1, &start);
    if (status) return status;
    int64_t left = duration;
    while (left > 0) {
        // Sleep can return before the requested interval on a tick boundary.
        Sleep((DWORD)((left + 999999) / 1000000));
        status = scpp_windows_clock_gettime(1, &now);
        if (status) return status;
        int64_t delta = now.seconds - start.seconds;
        if (delta > 86400) return 0;
        if (delta < 0 || (!delta && now.nanos < start.nanos)) return clock_error(ERROR_GEN_FAILURE);
        left = duration - (delta * 1000000000 + now.nanos - start.nanos);
    }
    return 0;
}
