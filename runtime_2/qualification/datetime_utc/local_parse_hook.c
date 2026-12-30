#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static int conversions;
static int round_trips;

static int is_mode(const char *mode)
{
    const char *selected = getenv("PROBE_LOCAL_PARSE");
    return selected && strcmp(selected, mode) == 0;
}

time_t mktime(struct tm *input)
{
    if (++conversions != 1 || input->tm_isdst != -1 || input->tm_wday != 0 ||
        input->tm_yday != 0 || input->tm_gmtoff != 0 || input->tm_zone != NULL) _Exit(120);
    if (is_mode("normalize")) {
        input->tm_year = 69;
        input->tm_mon = 11;
        input->tm_mday = 31;
        input->tm_hour = 23;
        input->tm_min = 59;
        input->tm_sec = 59;
        errno = EOVERFLOW;
        return -1;
    }
    if (is_mode("mismatch")) {
        errno = 0;
        return -1;
    }
    time_t (*next)(struct tm *) = dlsym(RTLD_NEXT, "mktime");
    if (next == NULL) _Exit(121);
    return next(input);
}

struct tm *localtime_r(const time_t *sample, struct tm *result)
{
    if (conversions != 1 || ++round_trips != 1 || *sample != -1) _Exit(122);
    if (is_mode("roundtrip-fail")) return NULL;
    struct tm *(*next)(const time_t *, struct tm *) = dlsym(RTLD_NEXT, "localtime_r");
    if (next == NULL) _Exit(123);
    return next(sample, result);
}

__attribute__((destructor))
static void verify_calls(void)
{
    const int no_host = is_mode("no-host");
    const int needs_round_trip = !no_host && !is_mode("positive");
    if (conversions != !no_host || round_trips != needs_round_trip) _Exit(124);
}
