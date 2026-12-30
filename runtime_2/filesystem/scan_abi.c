#define _GNU_SOURCE 1

#include <dirent.h>
#include <errno.h>
#include <stddef.h>
#include <stdint.h>
#include <string.h>

_Static_assert(sizeof(int) == 4 && _Alignof(int) == 4, "errno word");
_Static_assert(offsetof(struct dirent, d_reclen) == 16 &&
               _Generic(((struct dirent *)0)->d_reclen, uint16_t: 1, default: 0) &&
               _Alignof(uint16_t) == 2, "directory record length");
_Static_assert(offsetof(struct dirent, d_name) == 19, "directory name");
_Static_assert(_Generic(&opendir, DIR *(*)(const char *): 1, default: 0), "open declaration");
_Static_assert(_Generic(&readdir, struct dirent *(*)(DIR *): 1, default: 0), "read declaration");
_Static_assert(_Generic(&closedir, int (*)(DIR *): 1, default: 0), "close declaration");
_Static_assert(_Generic(&__errno_location, int *(*)(void): 1, default: 0), "errno declaration");
_Static_assert(_Generic(&memchr, void *(*)(const void *, int, size_t): 1, default: 0), "search declaration");
_Static_assert(sizeof(size_t) == 8, "search count");
