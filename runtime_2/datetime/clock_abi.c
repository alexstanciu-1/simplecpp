#define _POSIX_C_SOURCE 200809L
#include <errno.h>
#include <stddef.h>
#include <stdint.h>
#include <time.h>

/* This probe checks the target headers during publication. */
_Static_assert(_Generic((clockid_t)0, int: 1, default: 0), "Expected signed C int clockid_t");
_Static_assert(sizeof(int) == 4 && _Alignof(int) == 4, "Unexpected clockid_t width");
_Static_assert(CLOCK_REALTIME == 0 && CLOCK_MONOTONIC == 1, "Unexpected Linux clock selectors");
_Static_assert(sizeof(struct timespec) == 16 && _Alignof(struct timespec) == 8, "Unexpected timespec geometry");
_Static_assert(offsetof(struct timespec, tv_sec) == 0 && offsetof(struct timespec, tv_nsec) == 8, "Unexpected timespec fields");
_Static_assert(_Generic(((struct timespec *)0)->tv_sec, int64_t: 1, default: 0), "Expected signed i64 seconds");
_Static_assert(_Generic(((struct timespec *)0)->tv_nsec, int64_t: 1, default: 0), "Expected signed i64 nanoseconds");
_Static_assert(_Generic(&clock_gettime, int (*)(clockid_t, struct timespec *): 1, default: 0), "Unexpected clock_gettime declaration");
_Static_assert(EINTR == 4, "Unexpected Linux EINTR value");
_Static_assert(_Generic(&clock_nanosleep,
	int (*)(clockid_t, int, const struct timespec *, struct timespec *): 1, default: 0),
	"Unexpected clock_nanosleep declaration");
