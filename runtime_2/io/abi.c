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
