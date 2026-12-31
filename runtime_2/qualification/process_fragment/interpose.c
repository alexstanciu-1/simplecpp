#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <limits.h>
#include <poll.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/socket.h>
#include <sys/time.h>
#include <sys/wait.h>
#include <time.h>
#include <unistd.h>

static int active, expired, native_timeouts, accelerated_polls, reaps;
static pid_t child;

__attribute__((constructor)) static void activate(void) {
    const char *entry = getenv("SCPP_FRAGMENT_TEST_EXE");
    if (!entry) return;
    char path[PATH_MAX];
    const ssize_t length = readlink("/proc/self/exe", path, sizeof(path) - 1);
    if (length < 0) _exit(80);
    path[length] = 0;
    active = !strcmp(entry, path);
}

pid_t fork(void) {
    pid_t (*next)(void) = dlsym(RTLD_NEXT, "fork");
    const pid_t result = next();
    if (active && result > 0) child = result;
    return result;
}

pid_t waitpid(pid_t pid, int *status, int options) {
    pid_t (*next)(pid_t, int *, int) = dlsym(RTLD_NEXT, "waitpid");
    const pid_t result = next(pid, status, options);
    if (active && result > 0) {
        if (result != child) _exit(81);
        ++reaps;
    }
    return result;
}

int setsockopt(int fd, int level, int name, const void *value, socklen_t size) {
    int (*next)(int, int, int, const void *, socklen_t) = dlsym(RTLD_NEXT, "setsockopt");
    if (active && getenv("SCPP_FRAGMENT_TIMEOUT") && level == SOL_SOCKET && (name == SO_RCVTIMEO || name == SO_SNDTIMEO)) {
        const struct timeval *requested = value;
        if (size != sizeof(*requested) || requested->tv_sec != 30 || requested->tv_usec != 0) _exit(82);
        const struct timeval shortened = {1, 0};
        ++native_timeouts;
        return next(fd, level, name, &shortened, sizeof(shortened));
    }
    return next(fd, level, name, value, size);
}

int poll(struct pollfd *fds, nfds_t count, int time) {
    int (*next)(struct pollfd *, nfds_t, int) = dlsym(RTLD_NEXT, "poll");
    if (active && getenv("SCPP_FRAGMENT_POLL_ERROR") && count == 1 && fds[0].events == POLLIN) {
        errno = EIO;
        return -1;
    }
    if (active && getenv("SCPP_FRAGMENT_TIMEOUT") && count == 1 && fds[0].events == POLLIN) {
        if (time < 29900 || time > 30000) _exit(83);
        const int result = next(fds, count, 350);
        if (!result) { expired = 1; ++accelerated_polls; }
        return result;
    }
    return next(fds, count, time);
}

int clock_gettime(clockid_t type, struct timespec *time) {
    int (*next)(clockid_t, struct timespec *) = dlsym(RTLD_NEXT, "clock_gettime");
    const int result = next(type, time);
    if (!result && active && expired && type == CLOCK_MONOTONIC) time->tv_sec += 31;
    return result;
}

__attribute__((destructor)) static void finish(void) {
    if (active) {
        fprintf(stderr, "%d reaped %d native timeouts %d accelerated polls\n", reaps, native_timeouts, accelerated_polls);
        if (reaps != 1) _exit(84);
    }
}
