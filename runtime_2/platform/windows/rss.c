#include <stdint.h>
#include <stddef.h>

#if __STDC_HOSTED__
#define WIN32_LEAN_AND_MEAN
#define PSAPI_VERSION 2
#include <windows.h>
#include <psapi.h>
#else
typedef unsigned long DWORD;
typedef struct {
    DWORD cb, PageFaultCount;
    size_t PeakWorkingSetSize, WorkingSetSize, rest[6];
} PROCESS_MEMORY_COUNTERS;
typedef struct {
    DWORD architecture, dwPageSize;
    uintptr_t minimum, maximum, mask;
    DWORD count, type, granularity;
    unsigned short level, revision;
} SYSTEM_INFO;
__declspec(dllimport) void *__stdcall GetCurrentProcess(void);
__declspec(dllimport) void __stdcall GetSystemInfo(SYSTEM_INFO *);
__declspec(dllimport) int __stdcall K32GetProcessMemoryInfo(void *, PROCESS_MEMORY_COUNTERS *, DWORD);
#endif

_Static_assert(sizeof(PROCESS_MEMORY_COUNTERS) == 72 && offsetof(PROCESS_MEMORY_COUNTERS, PeakWorkingSetSize) == 8
               && offsetof(PROCESS_MEMORY_COUNTERS, WorkingSetSize) == 16, "Win64 working set layout");
_Static_assert(sizeof(SYSTEM_INFO) == 48 && offsetof(SYSTEM_INFO, dwPageSize) == 4, "Win64 system info layout");

int64_t scpp_windows_peak_kib(void)
{
    PROCESS_MEMORY_COUNTERS info;
    if (!K32GetProcessMemoryInfo(GetCurrentProcess(), &info, sizeof info) ||
        info.PeakWorkingSetSize > INT64_MAX) return 0;
    return (int64_t)(info.PeakWorkingSetSize / 1024);
}

int64_t scpp_windows_current_pages(int64_t *page_size)
{
    SYSTEM_INFO system;
    PROCESS_MEMORY_COUNTERS info;
    *page_size = 0;
    GetSystemInfo(&system);
    if (!system.dwPageSize || !K32GetProcessMemoryInfo(GetCurrentProcess(), &info, sizeof info) ||
        info.WorkingSetSize > INT64_MAX || info.WorkingSetSize % system.dwPageSize) return 0;
    *page_size = system.dwPageSize;
    return (int64_t)(info.WorkingSetSize / system.dwPageSize);
}
