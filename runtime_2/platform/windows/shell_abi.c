#include <stdio.h>
#include <stdint.h>

_Static_assert(sizeof(FILE *) == 8 && _Alignof(FILE *) == 8, "Win64 stream token");
_Static_assert(sizeof(int) == 4 && sizeof(size_t) == 8 && sizeof(wchar_t) == 2, "Win64 pipe lengths");
_Static_assert(_Generic(&_wpopen, FILE *(*)(const wchar_t *, const wchar_t *): 1, default: 0), "_wpopen");
_Static_assert(_Generic(&_pclose, int (*)(FILE *): 1, default: 0), "_pclose");
_Static_assert(_Generic(&fread, size_t (*)(void *, size_t, size_t, FILE *): 1, default: 0), "fread");
_Static_assert(_Generic(&ferror, int (*)(FILE *): 1, default: 0), "ferror");
