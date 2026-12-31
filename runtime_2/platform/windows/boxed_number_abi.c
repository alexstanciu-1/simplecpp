#include <float.h>
#if !defined(_WIN64) || !defined(_M_X64)
#error Expected Windows x64
#endif

#if __STDC_HOSTED__
#include <locale.h>
#include <stdlib.h>
#else
// The WSL stage uses the same opaque pointer and C calling convention as UCRT.
#define LC_NUMERIC 4
typedef struct __crt_locale_pointers *_locale_t;
_locale_t __cdecl _create_locale(int, const char *);
void __cdecl _free_locale(_locale_t);
double __cdecl _strtod_l(const char *, char **, _locale_t);
#endif

// Probe the installed UCRT declarations at native publication.
_Static_assert(LC_NUMERIC == 4 && sizeof(_locale_t) == 8, "JSON numeric locale ABI");
_Static_assert(sizeof(double) == 8 && DBL_MANT_DIG == 53 && DBL_MAX_EXP == 1024, "JSON binary64 ABI");
_Static_assert(_Generic(&_create_locale, _locale_t (*)(int, const char *): 1, default: 0), "_create_locale ABI");
_Static_assert(_Generic(&_free_locale, void (*)(_locale_t): 1, default: 0), "_free_locale ABI");
_Static_assert(_Generic(&_strtod_l, double (*)(const char *, char **, _locale_t): 1, default: 0), "_strtod_l ABI");
