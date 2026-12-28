#define _GNU_SOURCE
#include <float.h>
#include <locale.h>
#include <stdlib.h>

_Static_assert(LC_NUMERIC_MASK == 2, "JSON numeric locale mask");
_Static_assert(sizeof(locale_t) == 8, "JSON locale handle ABI");
_Static_assert(sizeof(double) == 8 && DBL_MANT_DIG == 53 && DBL_MAX_EXP == 1024, "JSON binary64 ABI");
_Static_assert(_Generic(&newlocale, locale_t (*)(int, const char *, locale_t): 1, default: 0), "newlocale ABI");
_Static_assert(_Generic(&freelocale, void (*)(locale_t): 1, default: 0), "freelocale ABI");
_Static_assert(_Generic(&strtod_l, double (*)(const char *, char **, locale_t): 1, default: 0), "strtod_l ABI");
