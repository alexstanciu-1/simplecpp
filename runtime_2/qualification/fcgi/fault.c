#define _GNU_SOURCE

#include <dlfcn.h>
#include <errno.h>
#include <fcgiapp.h>
#include <poll.h>
#include <stdlib.h>
#include <string.h>
#include <sys/socket.h>

static int fault(const char *name) {
    const char *selected = getenv("SCPP_FCGI_FAULT");
    return selected && !strcmp(selected, name);
}

int FCGX_PutStr(const char *text, int length, FCGX_Stream *stream) {
    if (fault("write")) return -1;
    int (*next)(const char *, int, FCGX_Stream *) = dlsym(RTLD_NEXT, "FCGX_PutStr");
    return next(text, length, stream);
}

int listen(int fd, int backlog) {
    if (fault("listen-denied")) {
        errno = EACCES;
        return -1;
    }
    int (*next)(int, int) = dlsym(RTLD_NEXT, "listen");
    return next(fd, backlog);
}

int poll(struct pollfd *items, nfds_t count, int timeout) {
    static int injected;
    if (!injected && count == 1 && (items[0].events & POLLIN)) {
        if (fault("poll") || fault("poll-interrupt")) {
            injected = 1;
            errno = fault("poll") ? EIO : EINTR;
            return -1;
        }
    }
    int (*next)(struct pollfd *, nfds_t, int) = dlsym(RTLD_NEXT, "poll");
    return next(items, count, timeout);
}
