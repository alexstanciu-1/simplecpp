#define _POSIX_C_SOURCE 200809L
#include <stddef.h>
#include <limits.h>
#include <time.h>

/* This probe is compiled against the selected target headers and never linked. */
_Static_assert((time_t)-1 < 0 && sizeof(time_t) * CHAR_BIT == 64, "Expected signed 64-bit time_t");
_Static_assert(sizeof(time_t) == 8 && _Alignof(time_t) == 8, "Unexpected time_t layout");
_Static_assert(sizeof(int) == 4 && _Alignof(int) == 4, "Unexpected C int layout");
_Static_assert(sizeof(struct tm) == 56 && _Alignof(struct tm) == 8, "Unexpected struct tm layout");

#define CHECK_FIELD(name, offset) \
	_Static_assert(_Generic(((struct tm *)0)->name, int: 1, default: 0) \
		&& offsetof(struct tm, name) == offset, "Unexpected struct tm field " #name)
CHECK_FIELD(tm_sec, 0);
CHECK_FIELD(tm_min, 4);
CHECK_FIELD(tm_hour, 8);
CHECK_FIELD(tm_mday, 12);
CHECK_FIELD(tm_mon, 16);
CHECK_FIELD(tm_year, 20);
CHECK_FIELD(tm_isdst, 32);

_Static_assert(_Generic(&gmtime_r, struct tm *(*)(const time_t *, struct tm *): 1, default: 0),
	"Unexpected gmtime_r signature");
_Static_assert(_Generic(&localtime_r, struct tm *(*)(const time_t *, struct tm *): 1, default: 0),
	"Unexpected localtime_r signature");
_Static_assert(_Generic(&mktime, time_t (*)(struct tm *): 1, default: 0),
	"Unexpected mktime signature");
