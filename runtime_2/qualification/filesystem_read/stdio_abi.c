#include <stdio.h>
#include <stddef.h>

_Static_assert(sizeof(void *) == 8, "platform pointer width");
_Static_assert(sizeof(size_t) == 8, "platform size_t width");
_Static_assert(sizeof(int) == 4, "platform int width");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fopen), FILE *(*)(const char *, const char *)), "fopen type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fread), size_t (*)(void *, size_t, size_t, FILE *)), "fread type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fwrite), size_t (*)(const void *, size_t, size_t, FILE *)), "fwrite type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&ferror), int (*)(FILE *)), "ferror type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fclose), int (*)(FILE *)), "fclose type");
