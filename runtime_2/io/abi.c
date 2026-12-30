#include <stdint.h>
#include <stdio.h>

_Static_assert(sizeof(void *) == 8 && sizeof(uintptr_t) == 8 && _Alignof(FILE *) == 8, "LP64 stream token");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fopen), FILE *(*)(const char *, const char *)), "fopen");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fclose), int (*)(FILE *)), "fclose");

_Static_assert(sizeof(long) == 8 && sizeof(size_t) == 8, "LP64 stream position and length");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fwrite), size_t (*)(const void *, size_t, size_t, FILE *)), "fwrite");
_Static_assert(__builtin_types_compatible_p(__typeof__(&ftell), long (*)(FILE *)), "ftell");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fflush), int (*)(FILE *)), "fflush");
_Static_assert(__builtin_types_compatible_p(__typeof__(&feof), int (*)(FILE *)), "feof");
_Static_assert(__builtin_types_compatible_p(__typeof__(&ferror), int (*)(FILE *)), "ferror");

_Static_assert(SEEK_SET == 0 && SEEK_CUR == 1 && SEEK_END == 2, "stream origins");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fseek), int (*)(FILE *, long, int)), "fseek");
_Static_assert(__builtin_types_compatible_p(__typeof__(&clearerr), void (*)(FILE *)), "clearerr");

_Static_assert(__builtin_types_compatible_p(__typeof__(&fread), size_t (*)(void *, size_t, size_t, FILE *)), "fread");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fgetc), int (*)(FILE *)) && EOF == -1, "fgetc");

_Static_assert(__builtin_types_compatible_p(__typeof__(&stdin), FILE **), "stdin pointer global");
_Static_assert(__builtin_types_compatible_p(__typeof__(&stdout), FILE **), "stdout pointer global");
_Static_assert(__builtin_types_compatible_p(__typeof__(&stderr), FILE **), "stderr pointer global");
_Static_assert(__builtin_types_compatible_p(__typeof__(&snprintf), int (*)(char *, size_t, const char *, ...)), "stdio word formatting");
