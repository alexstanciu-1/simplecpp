#define _GNU_SOURCE
#include <assert.h>
#include <dlfcn.h>
#include <errno.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static unsigned attempts;

static int response(const char *endpoint, const struct timespec *request, struct timespec *remaining)
{
    const char *test = getenv("SCPP_WAIT_MODE");
    assert(test != NULL);
    fprintf(stderr, "%s:%ld.%09ld\n", endpoint, (long)request->tv_sec, request->tv_nsec);
    ++attempts;
    if (!strcmp(test, "real")) return -1;
    if (!strcmp(test, "max") && attempts == 5) {
        fputs("probe limit\n", stderr);
        fflush(stdout);
        _Exit(89);
    }
    if (!strcmp(test, "error") || !strcmp(test, "max")) return EINVAL;
    if (attempts == 1 && (!strcmp(test, "interrupt") || !strcmp(test, "mixed"))) {
        *remaining = (struct timespec){0, 9000123};
        return EINTR;
    }
    if (!strcmp(test, "interrupt") && attempts == 2) {
        *remaining = (struct timespec){0, 4000456};
        return EINTR;
    }
    if (attempts == 1 && !strcmp(test, "first")) return EINVAL;
    if (attempts == 2 && (!strcmp(test, "mixed") || !strcmp(test, "late"))) return EINVAL;
    if (attempts == 3 && !strcmp(test, "third")) return EINVAL;
    return 0;
}

int nanosleep(const struct timespec *request, struct timespec *remaining)
{
    const int status = response("nanosleep", request, remaining);
    if (status < 0) {
        int (*real_sleep)(const struct timespec *, struct timespec *) = dlsym(RTLD_NEXT, "nanosleep");
        assert(real_sleep != NULL);
        return real_sleep(request, remaining);
    }
    if (status != 0) errno = status;
    return status == 0 ? 0 : -1;
}

int clock_nanosleep(clockid_t clock, int flags, const struct timespec *request, struct timespec *remaining)
{
    assert(clock == CLOCK_MONOTONIC && flags == 0);
    const int status = response("clock_nanosleep", request, remaining);
    if (status >= 0) return status;
    int (*real_sleep)(clockid_t, int, const struct timespec *, struct timespec *) = dlsym(RTLD_NEXT, "clock_nanosleep");
    assert(real_sleep != NULL);
    return real_sleep(clock, flags, request, remaining);
}

int clock_gettime(clockid_t clock, struct timespec *time)
{
    fprintf(stderr, "clock_gettime:%d\n", clock);
    int (*real_clock)(clockid_t, struct timespec *) = dlsym(RTLD_NEXT, "clock_gettime");
    assert(real_clock != NULL);
    return real_clock(clock, time);
}
