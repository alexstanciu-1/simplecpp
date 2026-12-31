/* Only the test executable defines these two host calls. The SDK's Darwin
 * adapter still converts nanosleep's errno into its direct return code. */
#include <errno.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static unsigned calls;

int clock_gettime(clockid_t clock, struct timespec *sample)
{
    const char *role = getenv("PROBE_ROLE");
    if (++calls != 1 || !role || clock != (!strcmp(role, "mono") ? CLOCK_MONOTONIC : CLOCK_REALTIME))
        _Exit(90);
    const int code = atoi(getenv("PROBE_FAULT"));
    *sample = (struct timespec){99, -1};
    errno = code < 0 ? EIO : code;
    return code < 0 ? 0 : -1;
}

int nanosleep(const struct timespec *request, struct timespec *remaining)
{
    const int code = atoi(getenv("PROBE_FAULT"));
    if (++calls > 2 || request == remaining || request->tv_sec != 0 ||
        request->tv_nsec != (calls == 1 ? 2000000 : 912345)) _Exit(91);
    if (calls == 1) {
        *remaining = (struct timespec){0, code < 0 ? 1000000000 : 912345};
        errno = EINTR;
        return -1;
    }
    errno = code;
    return -1;
}
