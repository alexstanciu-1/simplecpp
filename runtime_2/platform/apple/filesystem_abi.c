/* Xcode checks for direct Darwin filesystem calls on Apple Silicon. */
#include <dirent.h>
#include <errno.h>
#include <fcntl.h>
#include <stddef.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/file.h>
#include <sys/stat.h>
#include <unistd.h>

#define FIELD(field,offset,bytes) \
    _Static_assert(offsetof(struct stat, field) == offset && sizeof(((struct stat *)0)->field) == bytes, #field)
#define SIGNATURE(name,type) _Static_assert(__builtin_types_compatible_p(__typeof__(&name), type), #name)

_Static_assert(sizeof(struct stat) == 144 && _Alignof(struct stat) == 8, "stat buffer geometry");
FIELD(st_dev, 0, 4);
FIELD(st_mode, 4, 2);
FIELD(st_ino, 8, 8);
FIELD(st_mtimespec.tv_sec, 48, 8);
FIELD(st_size, 96, 8);
_Static_assert((mode_t)-1 > 0 && _Alignof(mode_t) == 2 && _Alignof(dev_t) == 4 && _Alignof(ino_t) == 8, "identity");
_Static_assert(S_IFMT == 0170000 && S_IFREG == 0100000 && S_IFDIR == 0040000 && S_IFLNK == 0120000, "types");
_Static_assert((S_ISUID | S_ISGID | S_ISVTX | S_IRWXU | S_IRWXG | S_IRWXO) == 07777, "permissions");
_Static_assert(AT_FDCWD == -2 && AT_SYMLINK_NOFOLLOW == 32, "lookup flags");
_Static_assert(sizeof(struct timespec) == 16 && offsetof(struct timespec, tv_nsec) == 8, "timespec");
_Static_assert(UTIME_NOW == -1 && UTIME_OMIT == -2, "timestamp controls");
_Static_assert(offsetof(struct dirent, d_reclen) == 16 && sizeof(((struct dirent *)0)->d_reclen) == 2
    && offsetof(struct dirent, d_name) == 21, "directory geometry");
_Static_assert(O_RDONLY == 0 && O_WRONLY == 1 && O_RDWR == 2 && O_CREAT == 512, "open access");
_Static_assert(O_CLOEXEC == 0x1000000 && O_NOFOLLOW == 256 && O_NONBLOCK == 4, "open controls");
_Static_assert(LOCK_SH == 1 && LOCK_EX == 2 && LOCK_NB == 4 && LOCK_UN == 8, "lock controls");
_Static_assert(ENOENT == 2 && EINTR == 4 && EWOULDBLOCK == 35 && EAGAIN == EWOULDBLOCK, "retry and contention");
_Static_assert(sizeof(pid_t) == 4 && (pid_t)-1 < 0 && sizeof(int) == 4 && _Alignof(int) == 4, "pid and errno");
_Static_assert(sizeof(size_t) == 8 && sizeof(ssize_t) == 8 && sizeof(off_t) == 8 && (off_t)-1 < 0, "I/O words");
SIGNATURE(__error, int *(*)(void));
SIGNATURE(strerror_r, int (*)(int, char *, size_t));
SIGNATURE(opendir, DIR *(*)(const char *));
SIGNATURE(readdir, struct dirent *(*)(DIR *));
SIGNATURE(closedir, int (*)(DIR *));
SIGNATURE(memchr, void *(*)(const void *, int, size_t));
SIGNATURE(open, int (*)(const char *, int, ...));
SIGNATURE(close, int (*)(int));
SIGNATURE(mkostemp, int (*)(char *, int));
SIGNATURE(unlink, int (*)(const char *));
SIGNATURE(fstatat, int (*)(int, const char *, struct stat *, int));
SIGNATURE(lstat, int (*)(const char *, struct stat *));
SIGNATURE(fstat, int (*)(int, struct stat *));
SIGNATURE(mkdir, int (*)(const char *, mode_t));
SIGNATURE(utimensat, int (*)(int, const char *, const struct timespec *, int));
SIGNATURE(ftruncate, int (*)(int, off_t));
SIGNATURE(fchmod, int (*)(int, mode_t));
SIGNATURE(flock, int (*)(int, int));
SIGNATURE(getpid, pid_t (*)(void));
SIGNATURE(pread, ssize_t (*)(int, void *, size_t, off_t));
SIGNATURE(read, ssize_t (*)(int, void *, size_t));
SIGNATURE(write, ssize_t (*)(int, const void *, size_t));
SIGNATURE(fopen, FILE *(*)(const char *, const char *));
SIGNATURE(fclose, int (*)(FILE *));
