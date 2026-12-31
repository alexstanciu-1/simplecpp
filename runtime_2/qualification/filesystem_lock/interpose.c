#define _GNU_SOURCE 1

#include <dlfcn.h>
#include <errno.h>
#include <stdbool.h>
#include <stdlib.h>
#include <string.h>
#include <sys/file.h>
#include <sys/stat.h>
#include <unistd.h>

static int descriptor = -1;
static unsigned acquisitions, unlocks, closes, pids, denied;

static bool mode_is(const char *mode) {
    const char *selected = getenv("SCPP_TRACE_LOCK");
    return selected && strcmp(selected, mode) == 0;
}

void *__libc_malloc(size_t size);

void *malloc(size_t size) {
    if (acquisitions == 2 && !denied && mode_is("allocation")) {
        if (size != 48) abort();
        ++denied;
        errno = ENOMEM;
        return NULL;
    }
    return __libc_malloc(size);
}

int fstat(int fd, struct stat *info) {
    int (*native_stat)(int, struct stat *) = dlsym(RTLD_NEXT, "fstat");
    if (fd > 2 && !closes && (mode_is("stat") || mode_is("pin-stat"))) {
        descriptor = fd;
        errno = EACCES;
        return -1;
    }
    return native_stat(fd, info);
}

int flock(int fd, int operation) {
    int (*native_flock)(int, int) = dlsym(RTLD_NEXT, "flock");
    if (operation != LOCK_UN) {
        if (operation != (LOCK_EX | LOCK_NB) || (descriptor >= 0 && fd != descriptor)) abort();
        descriptor = fd;
        if (++acquisitions == 1) {
            errno = EINTR;
            return -1;
        }
        if (acquisitions == 2 && mode_is("acquire")) {
            errno = EACCES;
            return -1;
        }
    } else {
        if (fd != descriptor || mode_is("inherited")) abort();
        if (++unlocks == 1 && mode_is("unlock")) {
            errno = EIO;
            return -1;
        }
    }
    return native_flock(fd, operation);
}

int close(int fd) {
    int (*native_close)(int) = dlsym(RTLD_NEXT, "close");
    int status = native_close(fd);
    if (descriptor >= 0 && fd == descriptor) {
        ++closes;
        descriptor = -1;
        if (mode_is("close")) {
            errno = EIO;
            return -1;
        }
    }
    return status;
}

pid_t getpid(void) {
    pid_t (*native_getpid)(void) = dlsym(RTLD_NEXT, "getpid");
    return native_getpid() + (mode_is("inherited") && ++pids > 1 ? 1 : 0);
}

__attribute__((destructor)) static void verify(void) {
    if (mode_is("pin-stat")) {
        if (acquisitions || unlocks || closes != 1 || descriptor >= 0) abort();
        return;
    }
    if (acquisitions != (mode_is("acquire") ? 3u : 2u) ||
        closes != (mode_is("stat") || mode_is("acquire") ? 2u : 1u) || descriptor >= 0) abort();
    unsigned expected = mode_is("inherited") ? 0 : (mode_is("unlock") ? 2 : 1);
    if (unlocks != expected || denied != (unsigned)mode_is("allocation")) abort();
}
