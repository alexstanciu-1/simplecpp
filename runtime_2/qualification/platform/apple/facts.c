#include <dirent.h>
#include <errno.h>
#include <fcntl.h>
#include <stddef.h>
#include <stdio.h>
#include <sys/resource.h>
#include <sys/stat.h>
#include <sys/types.h>
#include <time.h>

_Static_assert(sizeof(void *) == 8 && sizeof(long) == 8, "LP64 required");
_Static_assert(sizeof(time_t) == 8 && sizeof(off_t) == 8, "64-bit time and offsets required");

// Evaluate target SDK constants during compilation, including for non-runnable slices.
const long long facts[] = {
    sizeof(struct stat), _Alignof(struct stat), offsetof(struct stat, st_size),
    offsetof(struct stat, st_mtimespec), sizeof(struct dirent), offsetof(struct dirent, d_name),
    sizeof(struct rusage), offsetof(struct rusage, ru_maxrss), sizeof(struct timespec),
    O_CREAT, O_EXCL, O_NOFOLLOW, AT_FDCWD, CLOCK_MONOTONIC, EAGAIN, ENOTSUP
};

int main(void)
{
    struct stat value;
    if (stat(".", &value) || !S_ISDIR(value.st_mode)) return 1;
    return 0;
}
