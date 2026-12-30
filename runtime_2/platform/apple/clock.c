#include <errno.h>
#include <stddef.h>
#include <time.h>

_Static_assert(sizeof(clockid_t) == 4 && sizeof(int) == 4, "Darwin clock selector");
_Static_assert(CLOCK_REALTIME == 0 && CLOCK_MONOTONIC == 6 && EINTR == 4, "Darwin clock constants");
_Static_assert(sizeof(struct timespec) == 16 && _Alignof(struct timespec) == 8, "Darwin timespec");
_Static_assert(offsetof(struct timespec, tv_sec) == 0 && offsetof(struct timespec, tv_nsec) == 8, "time offsets");
_Static_assert(sizeof(time_t) == 8 && (time_t)-1 < 0 && sizeof(long) == 8, "signed time words");
_Static_assert(_Generic(&clock_gettime, int (*)(clockid_t, struct timespec *): 1, default: 0), "clock_gettime");
_Static_assert(_Generic(&nanosleep, int (*)(const struct timespec *, struct timespec *): 1, default: 0), "nanosleep");

/* The authored scheduler only requests relative monotonic waits. Its caller owns EINTR retry. */
int scpp_apple_clock_nanosleep(int clock, int flags, const struct timespec *request, struct timespec *remaining)
{
    if (clock != CLOCK_MONOTONIC || flags != 0 || !request || !remaining) return EINVAL;
    return nanosleep(request, remaining) == 0 ? 0 : errno;
}
