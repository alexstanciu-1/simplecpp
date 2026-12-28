#include <stdint.h>
#include <stdio.h>

_Static_assert(sizeof(void *) == 8 && sizeof(uintptr_t) == 8 && _Alignof(FILE *) == 8, "LP64 stream token");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fopen), FILE *(*)(const char *, const char *)), "fopen");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fclose), int (*)(FILE *)), "fclose");
