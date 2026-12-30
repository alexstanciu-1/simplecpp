#define _GNU_SOURCE 1

#include <fcntl.h>
#include <stdlib.h>
#include <unistd.h>

_Static_assert(O_CLOEXEC == 02000000, "atomic close-on-exec");
_Static_assert(_Generic(&mkostemp, int (*)(char *, int): 1, default: 0), "reservation declaration");
_Static_assert(_Generic(&close, int (*)(int): 1, default: 0), "close declaration");
_Static_assert(_Generic(&unlink, int (*)(const char *): 1, default: 0), "rollback declaration");
