/* Compile the SDK's selected record against the Apple headers, then test the direct IR call. */
#include <errno.h>
#include <fcntl.h>
#include <stddef.h>
#include <stdint.h>
#include <stdio.h>
#include <sys/stat.h>
#include <unistd.h>

_Static_assert(sizeof(struct stat) == STAT_BYTES && _Alignof(struct stat) == STAT_ALIGNMENT, "stat");
_Static_assert(offsetof(struct stat, st_mode) == MODE_OFFSET && sizeof(mode_t) == MODE_BYTES, "mode");
_Static_assert(offsetof(struct stat, st_size) == SIZE_OFFSET && sizeof(off_t) == 8 && (off_t)-1 < 0, "size");
_Static_assert(offsetof(struct stat, st_mtimespec.tv_sec) == MTIME_SECONDS_OFFSET, "mtime");
_Static_assert(sizeof(time_t) == 8 && (time_t)-1 < 0 && _Alignof(time_t) == WORD_ALIGNMENT, "time");
_Static_assert(_Alignof(off_t) == WORD_ALIGNMENT && sizeof(int) == 4, "word and errno");
_Static_assert(AT_FDCWD == CURRENT_DIRECTORY && AT_SYMLINK_NOFOLLOW == NO_FOLLOW, "lookup");
_Static_assert(S_IFMT == TYPE_MASK && S_IFREG == REGULAR && S_IFDIR == DIRECTORY && S_IFLNK == SYMBOLIC_LINK, "types");
_Static_assert(_Generic(&fstatat, int (*)(int, const char *, struct stat *, int): 1, default: 0), "fstatat");
_Static_assert(_Generic(&__error, int *(*)(void): 1, default: 0), "errno");

extern uint32_t stamp(const char *, int64_t *, int64_t *);

int main(void)
{
    int64_t time = -12, size = -34;
    if (stamp("missing", &time, &size) != ENOENT || time != -12 || size != -34) return 1;
    int fd = open("bytes", O_CREAT | O_EXCL | O_WRONLY, 0600);
    if (fd < 0 || write(fd, "a\0b", 3) != 3 || close(fd)) return 2;
    const struct timespec times[] = {{1700000000, 0}, {1700000001, 123000000}};
    if (utimensat(AT_FDCWD, "bytes", times, 0) || symlink("bytes", "alias")) return 3;
    if (stamp("alias", &time, &size) || time != 1700000001 || size != 3) return 4;
    if (unlink("bytes") || stamp("alias", &time, &size) != ENOENT || time != 1700000001 || size != 3) return 5;
    if (unlink("alias")) return 6;
    puts("Darwin stamp passed with symlink following, whole seconds and failure preservation");
    return 0;
}
