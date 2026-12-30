#define _GNU_SOURCE 1

#include <dlfcn.h>
#include <errno.h>
#include <fcntl.h>
#include <stdarg.h>
#include <stdbool.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

static int pinned = -1;
static unsigned opens, reads, closes;

int open(const char *path, int flags, ...) {
    int (*native_open)(const char *, int, ...) = dlsym(RTLD_NEXT, "open");
    if (getenv("SCPP_TRACE_PIN") && strcmp(getenv("SCPP_TRACE_PIN"), path) == 0) {
        if (flags != (O_RDONLY | O_CLOEXEC | O_NOFOLLOW | O_NONBLOCK) || pinned >= 0) abort();
        if (++opens == 1) {
            errno = EINTR;
            return -1;
        }
        if (opens != 2) abort();
        pinned = native_open(path, flags);
        if (pinned < 0 || !(fcntl(pinned, F_GETFD) & FD_CLOEXEC)) abort();
        return pinned;
    }
    if ((flags & O_CREAT) || (flags & O_TMPFILE) == O_TMPFILE) {
        va_list args;
        va_start(args, flags);
        mode_t mode = va_arg(args, mode_t);
        va_end(args);
        return native_open(path, flags, mode);
    }
    return native_open(path, flags);
}

ssize_t pread(int fd, void *buffer, size_t count, off_t offset) {
    ssize_t (*native_read)(int, void *, size_t, off_t) = dlsym(RTLD_NEXT, "pread");
    if (pinned >= 0 && fd == pinned) {
        switch (++reads) {
        case 1:
            if (offset != 0) abort();
            errno = EINTR;
            return -1;
        case 2:
            if (offset != 0 || count == 0) abort();
            return native_read(fd, buffer, 1, offset);
        case 3:
            if (offset != 1) abort();
            errno = EIO;
            return -1;
        default:
            abort();
        }
    }
    return native_read(fd, buffer, count, offset);
}

int close(int fd) {
    int (*native_close)(int) = dlsym(RTLD_NEXT, "close");
    if (pinned >= 0 && fd == pinned) {
        ++closes;
        pinned = -1;
    }
    return native_close(fd);
}

__attribute__((destructor)) static void verify(void) {
    if (getenv("SCPP_TRACE_PIN") && (opens != 2 || reads != 3 || closes != 1 || pinned >= 0)) abort();
}
