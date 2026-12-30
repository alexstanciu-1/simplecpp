// Run in an empty scratch directory on the guest or native Linux filesystem.
#define _GNU_SOURCE 1
#include <dirent.h>
#include <errno.h>
#include <fcntl.h>
#include <float.h>
#include <stdbool.h>
#include <stddef.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/file.h>
#include <sys/resource.h>
#include <sys/stat.h>
#include <unistd.h>

extern int scpp_probe_stamp(const char *, int64_t *, int64_t *);
_Static_assert(__BYTE_ORDER__ == __ORDER_LITTLE_ENDIAN__, "little endian");
_Static_assert(sizeof(void *) == 8 && sizeof(long) == 8 && sizeof(int) == 4, "LP64");
_Static_assert(DBL_MANT_DIG == 53 && DBL_MAX_EXP == 1024 && sizeof(double) == 8, "binary64");

#define CHECK(expr) do { if (!(expr)) { \
    fprintf(stderr, "%s:%d failed %s (errno %d)\n", __FILE__, __LINE__, #expr, errno); \
    return 1; \
} } while (false)

int main(void) {
    char staged[] = "reserved-XXXXXX";
    const int fd = mkostemp(staged, O_CLOEXEC);
    CHECK(fd >= 0);
    CHECK(fcntl(fd, F_GETFD) == FD_CLOEXEC);
    const char name[] = "raw-\\-\xff";
    CHECK(rename(staged, name) == 0);
    const char data[] = {'a', '\0', '\r', '\n', '\xff'};
    CHECK(write(fd, data, sizeof data) == sizeof data);
    const struct timespec times[] = {{0, UTIME_OMIT}, {1700000000, 987654321}};
    CHECK(futimens(fd, times) == 0);
    CHECK(symlink(name, "alias") == 0);
    int64_t seconds = -1, size = -1;
    CHECK(scpp_probe_stamp("alias", &seconds, &size) == 0);
    CHECK(seconds == 1700000000 && size == sizeof data);
    CHECK(open("alias", O_RDONLY | O_NOFOLLOW) == -1 && errno == ELOOP);
    CHECK(flock(fd, LOCK_EX | LOCK_NB) == 0);
    const int other = open(name, O_RDONLY | O_NOFOLLOW | O_CLOEXEC);
    CHECK(other >= 0);
    CHECK(flock(other, LOCK_SH | LOCK_NB) == -1 && errno == EWOULDBLOCK);
    const int alias = dup(fd);
    CHECK(alias >= 0 && close(fd) == 0);
    CHECK(flock(other, LOCK_SH | LOCK_NB) == -1 && errno == EWOULDBLOCK);
    CHECK(close(alias) == 0 && flock(other, LOCK_SH | LOCK_NB) == 0);
    DIR *dir = opendir(".");
    CHECK(dir != NULL);
    bool found = false;
    for (;;) {
        errno = 0;
        const struct dirent *entry = readdir(dir);
        if (!entry) break;
        if (strcmp(name, entry->d_name) == 0) found = true;
    }
    CHECK(errno == 0 && found && closedir(dir) == 0);
    CHECK(rename(name, "moved") == 0);
    CHECK(scpp_probe_stamp("alias", &seconds, &size) == ENOENT);
    CHECK(seconds == 1700000000 && size == sizeof data);
    char bytes[sizeof data];
    CHECK(pread(other, bytes, sizeof bytes, 0) == sizeof bytes);
    CHECK(memcmp(bytes, data, sizeof data) == 0);
    CHECK(close(other) == 0 && unlink("alias") == 0 && unlink("moved") == 0);
    printf("{\"stat_bytes\":%zu,\"stat_alignment\":%zu,\"mode_offset\":%zu,\"size_offset\":%zu,"
                "\"mtime_seconds_offset\":%zu,\"device_offset\":%zu,\"inode_offset\":%zu,"
                "\"open_no_follow\":%d,\"name_offset\":%zu,\"record_size\":%zu,\"peak_offset\":%zu}",
                sizeof(struct stat), _Alignof(struct stat), offsetof(struct stat, st_mode),
                offsetof(struct stat, st_size), offsetof(struct stat, st_mtim.tv_sec),
                offsetof(struct stat, st_dev), offsetof(struct stat, st_ino), O_NOFOLLOW,
                offsetof(struct dirent, d_name), sizeof(struct rusage), offsetof(struct rusage, ru_maxrss));
}
