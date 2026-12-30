#define _GNU_SOURCE 1

#include <limits.h>
#include <stddef.h>
#include <stdint.h>
#include <sys/resource.h>

_Static_assert(RUSAGE_SELF == 0 && sizeof(__rusage_who_t) == 4 && _Alignof(__rusage_who_t) == 4,
               "resource-usage selector");
_Static_assert(CHAR_BIT == 8 && sizeof(struct rusage) == 144 && _Alignof(struct rusage) == 8,
               "resource-usage record");
_Static_assert(offsetof(struct rusage, ru_maxrss) == 32, "peak RSS field offset");
_Static_assert(_Generic(((struct rusage *)0)->ru_maxrss, int64_t: 1, default: 0), "signed peak RSS word");
_Static_assert(_Generic(&getrusage, int (*)(__rusage_who_t, struct rusage *): 1, default: 0),
               "resource-usage declaration");
