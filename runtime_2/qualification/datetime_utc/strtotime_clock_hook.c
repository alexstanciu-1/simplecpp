#include <errno.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static int sampled;

int clock_gettime(clockid_t clock, struct timespec *sample)
{
    const char *mode = getenv("PROBE_STRTOTIME_CLOCK");
    if (mode == NULL || strcmp(mode, "none") == 0 || clock != CLOCK_REALTIME || ++sampled != 1) _Exit(120);
    if (strcmp(mode, "failure") == 0) {
        errno = EIO;
        return -1;
    }
    sample->tv_sec = -1;
    sample->tv_nsec = 999999999;
    return 0;
}

__attribute__((destructor))
static void verify_samples(void)
{
    const char *mode = getenv("PROBE_STRTOTIME_CLOCK");
    const int expected = mode != NULL && strcmp(mode, "none") != 0;
    if (sampled != expected) _Exit(121);
}
