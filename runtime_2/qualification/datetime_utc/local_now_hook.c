#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>
#include <unistd.h>

static int sampled;
static int converted;

static int is_mode(const char *mode)
{
    const char *selected = getenv("PROBE_DATETIME_NOW");
    return selected && strcmp(selected, mode) == 0;
}

static time_t seconds(void)
{
    return is_mode("spring") ? 1710054000 : -1;
}

__attribute__((constructor))
static void unbuffer_output(void)
{
    if (setvbuf(stdout, NULL, _IONBF, 0) != 0) _Exit(120);
}

int clock_gettime(clockid_t clock, struct timespec *sample)
{
    if (clock != CLOCK_REALTIME || ++sampled != 1 || write(1, "C|", 2) != 2) _Exit(121);
    if (is_mode("clock-fail")) {
        errno = EIO;
        return -1;
    }
    sample->tv_sec = seconds();
    sample->tv_nsec = is_mode("invalid") ? -1 : 999999999;
    return 0;
}

struct tm *localtime_r(const time_t *sample, struct tm *result)
{
    if (sampled != 1 || ++converted != 1 || *sample != seconds() || write(1, "L|", 2) != 2) _Exit(122);
    if (is_mode("calendar-fail")) return NULL;
    struct tm *(*next)(const time_t *, struct tm *) = dlsym(RTLD_NEXT, "localtime_r");
    if (next == NULL) _Exit(123);
    return next(sample, result);
}

__attribute__((destructor))
static void verify_calls(void)
{
    int expected_clock = !is_mode("pattern-fail");
    int expected_calendar = expected_clock && !is_mode("clock-fail") && !is_mode("invalid");
    if (sampled != expected_clock || converted != expected_calendar) _Exit(124);
}
