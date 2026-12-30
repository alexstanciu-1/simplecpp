#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <process.h>
#include <stdio.h>
#include <errno.h>

// Exercise the two native failure paths without exhausting host resources.
static int __stdcall failed_counter(LARGE_INTEGER *counter)
{
    (void)counter;
    SetLastError(ERROR_TOO_MANY_OPEN_FILES);
    return 0;
}

static int launch_error;
static uintptr_t __cdecl failed_launch(void *security, unsigned stack, _beginthreadex_proc_type start,
                                       void *context, unsigned flags, unsigned *id)
{
    (void)security; (void)stack; (void)start; (void)context; (void)flags; (void)id;
    errno = launch_error;
    return 0;
}

#define QueryPerformanceCounter failed_counter
#define _beginthreadex failed_launch
#include "clock.c"
#include "workers.c"

static void *entry(void *arg) { return arg; }

int main(void)
{
    clock_sample sample = {17, 18}, request = {0, 1000000};
    if (scpp_windows_clock_gettime(1, &sample) != -1 || GetLastError() != 4) return 1;
    if (scpp_windows_clock_nanosleep(1, 0, &request, &sample) != -1 || GetLastError() != 4) return 2;
    if (sample.seconds != 17 || sample.nanos != 18) return 3;
    uintptr_t token = 123;
    launch_error = ENOMEM;
    if (scpp_windows_worker_thread_start(&token, NULL, entry, NULL) != EAGAIN || token != 123) return 4;
    launch_error = EACCES;
    if (scpp_windows_worker_thread_start(&token, NULL, entry, NULL) != EPERM || token != 123) return 5;
    puts("PASS injected native code 4, untouched clock outputs and failed launch ownership");
    return 0;
}
