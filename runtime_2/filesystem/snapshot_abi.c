#define _GNU_SOURCE 1

#include <errno.h>
#include <fcntl.h>
#include <stddef.h>
#include <stdio.h>
#include <sys/stat.h>
#include <time.h>
#include <unistd.h>

#ifndef SCPP_STAT_BYTES
#if defined(__aarch64__)
#define SCPP_STAT_BYTES 128
#define SCPP_MODE_OFFSET 16
#define SCPP_OPEN_NOFOLLOW 32768
#elif defined(__x86_64__)
#define SCPP_STAT_BYTES 144
#define SCPP_MODE_OFFSET 24
#define SCPP_OPEN_NOFOLLOW 131072
#else
#error Unqualified Linux filesystem layout
#endif
#endif

#define FIELD(field,offset,bytes) \
    _Static_assert(offsetof(struct stat, field) == offset && sizeof(((struct stat *)0)->field) == bytes, #field)

_Static_assert(sizeof(struct stat) == SCPP_STAT_BYTES && _Alignof(struct stat) == 8, "stat buffer geometry");
FIELD(st_dev,0,8);
FIELD(st_ino,8,8);
FIELD(st_mode,SCPP_MODE_OFFSET,4);
FIELD(st_size,48,8);
FIELD(st_mtim.tv_sec,88,8);
_Static_assert((dev_t)-1 > 0 && (ino_t)-1 > 0 && _Alignof(dev_t) == 8 && _Alignof(ino_t) == 8,
               "unsigned identity");
_Static_assert((off_t)-1 < 0 && (time_t)-1 < 0 && _Alignof(off_t) == 8 && _Alignof(time_t) == 8,
               "signed size and time");
_Static_assert(S_IFMT == 0170000 && S_IFREG == 0100000 && _Alignof(mode_t) == 4, "regular mode");
_Static_assert(sizeof(int) == 4 && _Alignof(int) == 4, "errno word");
_Static_assert(O_RDONLY == 0 && O_CLOEXEC == 0x80000 && O_NOFOLLOW == SCPP_OPEN_NOFOLLOW && O_NONBLOCK == 0x800,
               "open flags");
_Static_assert(EINTR == 4 && AT_SYMLINK_NOFOLLOW == 0x100 && AT_FDCWD == -100, "retry and status flags");
_Static_assert(__builtin_types_compatible_p(__typeof__(&open), int (*)(const char *, int, ...)), "open");
_Static_assert(__builtin_types_compatible_p(__typeof__(&lstat), int (*)(const char *, struct stat *)), "lstat");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fstat), int (*)(int, struct stat *)), "fstat");
_Static_assert(__builtin_types_compatible_p(__typeof__(&read), ssize_t (*)(int, void *, size_t)), "read");
_Static_assert(__builtin_types_compatible_p(__typeof__(&close), int (*)(int)), "close");
_Static_assert(__builtin_types_compatible_p(__typeof__(&__errno_location), int *(*)(void)), "errno");
_Static_assert(sizeof(ssize_t) == 8 && sizeof(size_t) == 8 && (ssize_t)-1 < 0, "read result and request");

_Static_assert(sizeof(struct timespec) == 16 && _Alignof(struct timespec) == 8
    && offsetof(struct timespec, tv_nsec) == 8 && sizeof(((struct timespec *)0)->tv_nsec) == 8, "timestamp array");
_Static_assert(ENOENT == 2 && UTIME_NOW == 1073741823 && UTIME_OMIT == 1073741822, "timestamp constants");
_Static_assert(__builtin_types_compatible_p(__typeof__(&utimensat), int (*)(int, const char *, const struct timespec *, int)), "utimensat");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fopen), FILE *(*)(const char *, const char *)), "fopen");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fclose), int (*)(FILE *)), "fclose");

_Static_assert(O_WRONLY == 1 && O_CREAT == 64 && (S_ISUID | S_ISGID | S_ISVTX | S_IRWXU | S_IRWXG | S_IRWXO) == 07777, "copy flags and permissions");
_Static_assert(__builtin_types_compatible_p(__typeof__(&ftruncate), int (*)(int, off_t)), "ftruncate");
_Static_assert(__builtin_types_compatible_p(__typeof__(&fchmod), int (*)(int, mode_t)), "fchmod");
_Static_assert(__builtin_types_compatible_p(__typeof__(&write), ssize_t (*)(int, const void *, size_t)), "write");
