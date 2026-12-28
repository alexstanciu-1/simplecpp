#define _GNU_SOURCE 1
#include <fcntl.h>
#include <sys/stat.h>
#include <unistd.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <stddef.h>

_Static_assert(sizeof(void *) == 8, "platform pointer width");
_Static_assert(sizeof(size_t) == 8, "platform size_t width");
_Static_assert(sizeof(int) == 4, "platform int width");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fopen), FILE *(*)(const char *, const char *)), "fopen type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fread), size_t (*)(void *, size_t, size_t, FILE *)), "fread type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fwrite), size_t (*)(const void *, size_t, size_t, FILE *)), "fwrite type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&ferror), int (*)(FILE *)), "ferror type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fclose), int (*)(FILE *)), "fclose type");

_Static_assert(__builtin_types_compatible_p(__typeof__(&fstatat), int (*)(int, const char *, struct stat *, int)), "fstatat type");
_Static_assert(sizeof(struct stat) == 144 && _Alignof(struct stat) == 8, "stat buffer geometry");
_Static_assert(offsetof(struct stat, st_mode) == 24 && sizeof(((struct stat *)0)->st_mode) == 4, "mode geometry");
_Static_assert(_Alignof(mode_t) == 4, "mode alignment");
_Static_assert(AT_FDCWD == -100 && AT_SYMLINK_NOFOLLOW == 256, "lookup flags");
_Static_assert(S_IFMT == 61440 && S_IFREG == 32768 && S_IFDIR == 16384 && S_IFLNK == 40960, "mode values");

_Static_assert(offsetof(struct stat, st_size) == 48, "size offset");
_Static_assert(sizeof(off_t) == 8 && _Alignof(off_t) == 8 && (off_t)-1 < 0, "signed file size");
_Static_assert(__builtin_types_compatible_p(__typeof__(((struct stat *)0)->st_size), off_t), "exact size type");
_Static_assert(offsetof(struct stat, st_mtim) + offsetof(struct timespec, tv_sec) == 88, "mtime seconds offset");
_Static_assert(sizeof(time_t) == 8 && _Alignof(time_t) == 8 && (time_t)-1 < 0, "signed seconds");
_Static_assert(__builtin_types_compatible_p(__typeof__(((struct stat *)0)->st_mtime), time_t), "exact seconds type");

_Static_assert(__builtin_types_compatible_p(__typeof__(&rename), int (*)(const char *, const char *)), "rename type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&mkdir), int (*)(const char *, mode_t)), "mkdir type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&rmdir), int (*)(const char *)), "rmdir type");
_Static_assert(sizeof(mode_t) == 4 && (mode_t)-1 > 0, "unsigned 32-bit mode_t");
_Static_assert((S_IRWXU | S_IRWXG | S_IRWXO) == 0777, "preview directory permissions");

_Static_assert(__builtin_types_compatible_p(__typeof__(&remove), int (*)(const char *)), "remove type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&unlink), int (*)(const char *)), "unlink type");

_Static_assert(__builtin_types_compatible_p(__typeof__(&realpath), char *(*)(const char *, char *)), "realpath type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&strlen), size_t (*)(const char *)), "strlen type");
_Static_assert(__builtin_types_compatible_p(__typeof__(&free), void (*)(void *)), "free type");
