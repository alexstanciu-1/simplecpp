#include <stdint.h>
#include <stdio.h>
#include <fcntl.h>
#include <io.h>

_Static_assert(sizeof(void *) == 8 && sizeof(size_t) == 8 && _Alignof(FILE *) == 8, "Win64 stream token");
_Static_assert(SEEK_SET == 0 && SEEK_CUR == 1 && SEEK_END == 2 && EOF == -1, "stream constants");
_Static_assert(_O_BINARY == 0x8000 && sizeof(long) == 4, "UCRT byte mode and LLP64");

#define CHECK(name, signature) _Static_assert(_Generic(&name, signature: 1, default: 0), #name)
CHECK(__acrt_iob_func, FILE *(*)(unsigned));
CHECK(_fileno, int (*)(FILE *));
CHECK(_setmode, int (*)(int, int));
CHECK(_ftelli64, int64_t (*)(FILE *));
CHECK(_fseeki64, int (*)(FILE *, int64_t, int));
CHECK(fclose, int (*)(FILE *));
CHECK(fwrite, size_t (*)(const void *, size_t, size_t, FILE *));
CHECK(fread, size_t (*)(void *, size_t, size_t, FILE *));
CHECK(fgetc, int (*)(FILE *));
CHECK(fflush, int (*)(FILE *));
CHECK(feof, int (*)(FILE *));
CHECK(ferror, int (*)(FILE *));
CHECK(clearerr, void (*)(FILE *));
