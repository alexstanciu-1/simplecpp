#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <limits.h>
#include <signal.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/wait.h>
#include <unistd.h>

static const char *selected;
static unsigned files, pipes, forks, waits, signals, reads;
static int tracked[11];
static unsigned acquired, released;
static pid_t owned_child;
static int close_wait_denied, pending_reported;

static int mode(const char *test) {
    return selected && !strcmp(selected, test);
}

static void track(int fd) {
    if (acquired >= sizeof(tracked) / sizeof(tracked[0])) _exit(80);
    tracked[acquired++] = fd;
}

__attribute__((constructor)) static void start_probe(void) {
    const char *entry = getenv("SCPP_CHILD_TEST_EXE");
    if (!entry) return;
    char path[PATH_MAX];
    const ssize_t length = readlink("/proc/self/exe", path, sizeof(path) - 1);
    if (length < 0) _exit(83);
    path[length] = 0;
    if (strcmp(entry, path)) return;
    selected = getenv("SCPP_CHILD_TEST");
    if (mode("sigchld")) signal(SIGCHLD, SIG_IGN);
}

int mkostemp(char *path, int flags) {
    int (*next)(char *, int) = dlsym(RTLD_NEXT, "mkostemp");
    if (!selected) return next(path, flags);
    ++files;
    if (mode("tempfile") && files == 3) { errno = ENOSPC; return -1; }
    const int fd = next(path, flags);
    if (fd >= 0) track(fd);
    return fd;
}

int pipe2(int pair[2], int flags) {
    int (*next)(int *, int) = dlsym(RTLD_NEXT, "pipe2");
    const int status = next(pair, flags);
    if (selected) {
        ++pipes;
        if (!status) { track(pair[0]); track(pair[1]); }
    }
    return status;
}

int close(int fd) {
    int (*next)(int) = dlsym(RTLD_NEXT, "close");
    for (unsigned i = 0; i < acquired; ++i) {
        if (tracked[i] == fd) { tracked[i] = -1; ++released; break; }
    }
    return next(fd);
}

pid_t fork(void) {
    pid_t (*next)(void) = dlsym(RTLD_NEXT, "fork");
    if (selected) ++forks;
    if (mode("fork")) { errno = EAGAIN; return -1; }
    const pid_t pid = next();
    if (pid > 0) owned_child = pid;
    return pid;
}

int kill(pid_t pid, int signal) {
    int (*next)(pid_t, int) = dlsym(RTLD_NEXT, "kill");
    if (mode("retire") && (pid != -owned_child || signal != SIGKILL)) _exit(84);
    if (selected) ++signals;
    return next(pid, signal);
}

pid_t waitpid(pid_t pid, int *status, int options) {
    pid_t (*next)(pid_t, int *, int) = dlsym(RTLD_NEXT, "waitpid");
    if (mode("close-wait") && pid == owned_child && signals == 1 && options == 0 && !close_wait_denied) {
        close_wait_denied = 1;
        errno = EIO;
        return -1;
    }
    const pid_t waited = next(pid, status, options);
    if (selected && waited > 0) ++waits;
    return waited;
}

int waitid(idtype_t type, id_t pid, siginfo_t *info, int flags) {
    int (*next)(idtype_t, id_t, siginfo_t *, int) = dlsym(RTLD_NEXT, "waitid");
    if (mode("lost") && owned_child > 0 && pid == (id_t)owned_child) {
        if (waitpid(owned_child, NULL, 0) != owned_child) _exit(81);
        owned_child = 0;
        errno = ECHILD;
        return -1;
    }
    if (mode("close-wait") && close_wait_denied && !pending_reported && pid == (id_t)owned_child) {
        if (!(flags & WNOHANG)) _exit(85);
        pending_reported = 1;
        memset(info, 0, sizeof(*info));
        return 0;
    }
    return next(type, pid, info, flags);
}

ssize_t pread(int fd, void *target, size_t count, off_t offset) {
    ssize_t (*next)(int, void *, size_t, off_t) = dlsym(RTLD_NEXT, "pread");
    if (selected) ++reads;
    if (mode("short-read") && reads == 4) return 0;
    if (mode("read") && reads == 4) { errno = EIO; return -1; }
    return next(fd, target, count, offset);
}

__attribute__((destructor)) static void end_probe(void) {
    if (!selected) return;
    if (acquired != released) _exit(82);
    if (mode("close-wait") && (!close_wait_denied || !pending_reported)) _exit(86);
    fprintf(stderr, "%u files %u pipes %u forks %u reaped %u signals %u preads %u/%u descriptors\n",
            files, pipes, forks, waits, signals, reads, released, acquired);
}
