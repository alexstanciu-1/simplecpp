#define _POSIX_C_SOURCE 200809L

#include <limits.h>
#include <stdio.h>

_Static_assert(CHAR_BIT == 8 && sizeof(FILE *) == 8 && _Alignof(FILE *) == 8, "LP64 pipe token");
_Static_assert(sizeof(int) == 4 && sizeof(size_t) == 8, "pipe result and range");
_Static_assert(_Generic(&popen, FILE *(*)(const char *, const char *): 1, default: 0), "popen");
_Static_assert(_Generic(&fread, size_t (*)(void *, size_t, size_t, FILE *): 1, default: 0), "fread");
_Static_assert(_Generic(&ferror, int (*)(FILE *): 1, default: 0), "ferror");
_Static_assert(_Generic(&pclose, int (*)(FILE *): 1, default: 0), "pclose");
