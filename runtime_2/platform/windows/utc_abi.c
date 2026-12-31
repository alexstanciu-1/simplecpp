#include <time.h>
#include <stddef.h>
#include <stdint.h>

_Static_assert(sizeof(time_t) == 8 && _Alignof(time_t) == 8 && (time_t)-1 < 0, "Win64 signed seconds");
_Static_assert(sizeof(struct tm) == 36 && _Alignof(struct tm) == 4, "UCRT calendar layout");
_Static_assert(sizeof(int) == 4 && _Alignof(int) == 4, "UCRT calendar field type");
#define FIELD(name, offset) _Static_assert(_Generic(((struct tm *)0)->name, int: 1, default: 0) \
    && offsetof(struct tm, name) == offset, #name)
FIELD(tm_sec, 0);
FIELD(tm_min, 4);
FIELD(tm_hour, 8);
FIELD(tm_mday, 12);
FIELD(tm_mon, 16);
FIELD(tm_year, 20);
FIELD(tm_wday, 24);
FIELD(tm_yday, 28);
FIELD(tm_isdst, 32);
#define CHECK(name, signature) _Static_assert(_Generic(&name, signature: 1, default: 0), #name)
CHECK(_gmtime64_s, int (*)(struct tm *, const int64_t *));
CHECK(_localtime64_s, int (*)(struct tm *, const int64_t *));
CHECK(_mktime64, int64_t (*)(struct tm *));
