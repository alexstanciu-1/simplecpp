#define _POSIX_C_SOURCE 200809L

#include <limits.h>
#include <stdio.h>
#include <unistd.h>

_Static_assert(CHAR_BIT == 8 && sizeof(int) == 4 && _Alignof(int) == 4, "int selector geometry");
_Static_assert(sizeof(long) == 8 && _Alignof(long) == 8, "wide page size");
_Static_assert(sizeof(long long) == 8 && _Alignof(long long) == 8, "signed resident-page slot");
_Static_assert(_SC_PAGESIZE == 30, "Linux page-size selector");
_Static_assert(_Generic(&sysconf, long (*)(int): 1, default: 0), "page-size declaration");
_Static_assert(_Generic(&fopen, FILE *(*)(const char *, const char *): 1, default: 0), "stream open declaration");
_Static_assert(_Generic(&fclose, int (*)(FILE *): 1, default: 0), "stream close declaration");
_Static_assert(_Generic(&fscanf, int (*)(FILE *, const char *, ...): 1, default: 0), "fixed grammar scanner declaration");

int fixed_scan(FILE *stream, long long *pages) {
    return fscanf(stream, "%*s %lld", pages);
}
