#include <stdio.h>

_Static_assert(sizeof(void *) == 8 && _Alignof(FILE *) == 8 && sizeof(size_t) == 8 && sizeof(int) == 4, "Linux LP64");
_Static_assert(__builtin_types_compatible_p(__typeof__(&stdout), FILE **), "libc stdout data symbol");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fwrite), size_t (*)(const void *, size_t, size_t, FILE *)), "fwrite");
_Static_assert(__builtin_types_compatible_p(__typeof__(&ferror), int (*)(FILE *)), "ferror");
_Static_assert(sizeof(long) == 8, "LP64 signed and unsigned decimal words");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fflush), int (*)(FILE *)), "fflush");
_Static_assert(__builtin_types_compatible_p(__typeof__(&snprintf), int (*)(char *, size_t, const char *, ...)), "snprintf");
