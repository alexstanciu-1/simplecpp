#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <limits.h>
#include <poll.h>
#include <signal.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/socket.h>
#include <sys/wait.h>
#include <unistd.h>

static const char *selected;
static unsigned sockets, pipes, forks, waits, signals, polls, reads, writes;
static unsigned acquired, released;
static int tracked[4];
static pid_t owned_child;

static int deny_output, denied_close;
extern void *__libc_malloc(size_t count);

void *malloc(size_t count) {
    if (deny_output) {
        deny_output = 0;
        errno = ENOMEM;
        return NULL;
    }
    return __libc_malloc(count);
}


static int mode(const char *test) {
    return selected && !strcmp(selected, test);
}

__attribute__((constructor)) static void activate(void) {
    const char *entry = getenv("SCPP_CHANNEL_TEST_EXE");
    if (!entry) return;
    char path[PATH_MAX];
    const ssize_t length = readlink("/proc/self/exe", path, sizeof(path) - 1);
    if (length < 0) _exit(80);
    path[length] = 0;
    if (!strcmp(entry, path)) selected = getenv("SCPP_CHANNEL_TEST");
}

static void track(const int pair[2]) {
    if (acquired + 2 > sizeof(tracked) / sizeof(tracked[0])) _exit(81);
    tracked[acquired++] = pair[0];
    tracked[acquired++] = pair[1];
}

int socketpair(int domain, int type, int protocol, int pair[2]) {
    int (*next)(int, int, int, int *) = dlsym(RTLD_NEXT, "socketpair");
    if (selected) ++sockets;
    if (mode("socketpair")) { errno = EMFILE; return -1; }
    const int status = next(domain, type, protocol, pair);
    if (selected && status == 0) track(pair);
    return status;
}

int pipe2(int pair[2], int flags) {
    int (*next)(int *, int) = dlsym(RTLD_NEXT, "pipe2");
    const int status = next(pair, flags);
    if (selected) {
        ++pipes;
        if (status == 0) track(pair);
    }
    return status;
}

int close(int fd) {
    int (*next)(int) = dlsym(RTLD_NEXT, "close");
    for (unsigned index = 0; index < acquired; ++index) {
        if (tracked[index] == fd) { tracked[index] = -1; ++released; break; }
    }
    return next(fd);
}

pid_t fork(void) {
    pid_t (*next)(void) = dlsym(RTLD_NEXT, "fork");
    if (selected) ++forks;
    if (mode("fork")) { errno = EAGAIN; return -1; }
    const pid_t result = next();
    if (selected && result > 0) owned_child = result;
    return result;
}

int kill(pid_t pid, int number) {
    int (*next)(pid_t, int) = dlsym(RTLD_NEXT, "kill");
    if (selected) {
        if (number != SIGKILL || pid != (mode("exec") ? owned_child : -owned_child) || waits) _exit(82);
        ++signals;
    }
    return next(pid, number);
}

int waitid(idtype_t type, id_t pid, siginfo_t *info, int flags) {
    int (*next)(idtype_t, id_t, siginfo_t *, int) = dlsym(RTLD_NEXT, "waitid");
    if ((mode("read-close-error") || mode("close-error")) && pid == (id_t)owned_child && !denied_close) {
        denied_close = 1;
        errno = EPERM;
        return -1;
    }
    return next(type, pid, info, flags);
}

pid_t waitpid(pid_t pid, int *status, int options) {
    pid_t (*next)(pid_t, int *, int) = dlsym(RTLD_NEXT, "waitpid");
    const pid_t result = next(pid, status, options);
    if (selected && result > 0) {
        if (result != owned_child || signals != 1) _exit(83);
        ++waits;
    }
    return result;
}

int poll(struct pollfd *fds, nfds_t count, int timeout) {
    int (*next)(struct pollfd *, nfds_t, int) = dlsym(RTLD_NEXT, "poll");
    if (selected) ++polls;
    if (mode("poll-error")) { errno = polls == 1 ? EINTR : EIO; return -1; }
    if (mode("read-error") || mode("read-close-error") || mode("write-error") || mode("progress")) {
        if (count != 1 || timeout < 1) _exit(84);
        fds[0].revents = mode("read-error") || mode("read-close-error") ? POLLIN : POLLOUT;
        return 1;
    }
    return next(fds, count, timeout);
}

ssize_t recv(int fd, void *target, size_t count, int flags) {
    ssize_t (*next)(int, void *, size_t, int) = dlsym(RTLD_NEXT, "recv");
    if (selected) ++reads;
    if (mode("read-error") || mode("read-close-error")) {
        if (count != 65536 || flags != MSG_DONTWAIT) _exit(85);
        errno = EIO;
        return -1;
    }
    const ssize_t result = next(fd, target, count, flags);
    if (result > 0 && mode("output-allocation")) deny_output = 1;
    return result;
}

ssize_t send(int fd, const void *bytes, size_t count, int flags) {
    ssize_t (*next)(int, const void *, size_t, int) = dlsym(RTLD_NEXT, "send");
    if (selected) ++writes;
    if (selected && (count > 65536 || flags != (MSG_DONTWAIT | MSG_NOSIGNAL))) _exit(86);
    if (mode("write-error")) { errno = EPIPE; return -1; }
    if (mode("progress")) return next(fd, bytes, 1, flags);
    return next(fd, bytes, count, flags);
}

__attribute__((destructor)) static void finish(void) {
    if (!selected) return;
    if (released != acquired) _exit(87);
    if ((mode("read-close-error") || mode("close-error")) && (!denied_close || waits != 1)) _exit(88);
    fprintf(stderr, "%u sockets %u pipes %u forks %u reaped %u signals %u polls %u reads %u writes %u/%u descriptors\n",
            sockets, pipes, forks, waits, signals, polls, reads, writes, released, acquired);
}
