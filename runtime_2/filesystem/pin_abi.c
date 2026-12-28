#define _GNU_SOURCE 1

#include <errno.h>
#include <fcntl.h>
#include <string.h>
#include <sys/stat.h>
#include <unistd.h>

/* The snapshot qualification covers open, close, lstat, fstat and struct stat. */
_Static_assert(__builtin_types_compatible_p(__typeof__(&pread), ssize_t (*)(int, void *, size_t, off_t)),
               "positioned descriptor read");
_Static_assert(__builtin_types_compatible_p(__typeof__(&strerror_r), char *(*)(int, char *, size_t)),
               "GNU strerror_r returns a borrowed description");
_Static_assert(sizeof(off_t) == 8 && (off_t)-1 < 0 && sizeof(ssize_t) == 8,
               "signed read offset and count");
_Static_assert(ENOENT == 2 && EINTR == 4, "pin absence and retry");
