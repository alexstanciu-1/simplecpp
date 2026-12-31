// Qualification-only POSIX boundary. Keep struct stat and errno private.
#define _POSIX_C_SOURCE 200809L
#include <errno.h>
#include <stdint.h>
#include <sys/stat.h>

_Static_assert(sizeof(off_t) == 8 && (off_t)-1 < 0, "signed file size");
_Static_assert(sizeof(time_t) == 8 && (time_t)-1 < 0, "signed timestamp");

int scpp_probe_stamp(const char *path, int64_t *seconds, int64_t *size) {
    struct stat status;
    if (stat(path, &status) != 0) return errno;
    *seconds = status.st_mtim.tv_sec;
    *size = status.st_size;
    return 0;
}
