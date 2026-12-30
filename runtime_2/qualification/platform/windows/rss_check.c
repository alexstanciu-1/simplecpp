#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <psapi.h>
#include <stdint.h>
#include <stdio.h>

int64_t scpp_windows_peak_kib(void);
int64_t scpp_windows_current_pages(int64_t *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s (%lu)\n", __LINE__, #test, GetLastError()); return __LINE__; } } while (0)

int main(void)
{
    SYSTEM_INFO system;
    GetSystemInfo(&system);
    int64_t page, start = scpp_windows_current_pages(&page);
    CHECK(page == system.dwPageSize && start > 0);
    int64_t peak = scpp_windows_peak_kib();
    CHECK(peak * 1024 >= start * page);
    size_t bytes = 16 * 1024 * 1024;
    volatile char *block = VirtualAlloc(NULL, bytes, MEM_RESERVE | MEM_COMMIT, PAGE_READWRITE);
    CHECK(block);
    for (size_t i = 0; i < bytes; i += system.dwPageSize) block[i] = 1;
    int64_t pages = scpp_windows_current_pages(&page);
    CHECK(page == system.dwPageSize && pages > start && pages * page >= (int64_t)bytes);
    int64_t high = scpp_windows_peak_kib();
    CHECK(high >= peak && high * 1024 >= pages * page);
    PROCESS_MEMORY_COUNTERS verify;
    CHECK(K32GetProcessMemoryInfo(GetCurrentProcess(), &verify, sizeof verify));
    CHECK(verify.PeakWorkingSetSize / 1024 >= (size_t)high);
    CHECK(VirtualFree((void *)block, 0, MEM_RELEASE));
    CHECK(scpp_windows_peak_kib() >= high);
    puts("PASS working set pages, system page size, peak KiB and release");
    return 0;
}
