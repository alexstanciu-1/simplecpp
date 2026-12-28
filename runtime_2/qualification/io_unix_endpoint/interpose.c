#define _GNU_SOURCE 1

#include <dlfcn.h>
#include <errno.h>
#include <fcntl.h>
#include <stdbool.h>
#include <stdlib.h>
#include <sys/socket.h>
#include <unistd.h>

static int descriptors[4];
static bool closed[4];
static unsigned sockets, accepts, sends, receives;

static int observe(int fd) {
    if (fd < 0 || sockets >= 4 || !(fcntl(fd, F_GETFD) & FD_CLOEXEC)) abort();
    descriptors[sockets++] = fd;
    return fd;
}

int socket(int domain, int type, int protocol) {
    int (*native_socket)(int, int, int) = dlsym(RTLD_NEXT, "socket");
    int fd = native_socket(domain, type, protocol);
    return domain == AF_UNIX ? observe(fd) : fd;
}

int accept4(int fd, struct sockaddr *address, socklen_t *length, int flags) {
    int (*native_accept)(int, struct sockaddr *, socklen_t *, int) = dlsym(RTLD_NEXT, "accept4");
    if (++accepts == 1) {
        errno = EINTR;
        return -1;
    }
    return observe(native_accept(fd, address, length, flags));
}

ssize_t send(int fd, const void *bytes, size_t count, int flags) {
    ssize_t (*native_send)(int, const void *, size_t, int) = dlsym(RTLD_NEXT, "send");
    if (!(flags & MSG_NOSIGNAL)) abort();
    if (++sends == 1) {
        errno = EINTR;
        return -1;
    }
    return native_send(fd, bytes, sends == 2 ? 2 : count, flags);
}

ssize_t recv(int fd, void *bytes, size_t count, int flags) {
    ssize_t (*native_recv)(int, void *, size_t, int) = dlsym(RTLD_NEXT, "recv");
    if (++receives == 1) {
        errno = EINTR;
        return -1;
    }
    return native_recv(fd, bytes, count, flags);
}

int close(int fd) {
    int (*native_close)(int) = dlsym(RTLD_NEXT, "close");
    for (unsigned index = 0; index < sockets; ++index) {
        if (descriptors[index] == fd && !closed[index]) {
            closed[index] = true;
            break;
        }
    }
    return native_close(fd);
}

__attribute__((destructor)) static void verify(void) {
    if (sockets != 4 || accepts != 2 || sends != 3 || receives < 4) abort();
    for (unsigned i = 0; i < sockets; ++i) if (!closed[i]) abort();
}
