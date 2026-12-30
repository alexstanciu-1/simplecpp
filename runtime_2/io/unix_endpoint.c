#define _GNU_SOURCE 1

#include <errno.h>
#include <fcntl.h>
#include <limits.h>
#include <poll.h>
#include <stdbool.h>
#include <stdint.h>
#include <string.h>
#include <sys/socket.h>
#include <sys/stat.h>
#include <sys/time.h>
#include <sys/un.h>
#include <time.h>
#include <unistd.h>

_Static_assert(sizeof(int) == 4 && sizeof(ssize_t) == 8 && sizeof(time_t) == 8,
               "LP64 Unix stream types");
#if defined(__APPLE__)
_Static_assert(sizeof(((struct sockaddr_un *)0)->sun_path) == 104, "pathname capacity");
_Static_assert(sizeof(dev_t) == 4 && sizeof(ino_t) == 8, "stat identity words");
#else
_Static_assert(sizeof(((struct sockaddr_un *)0)->sun_path) == 108, "pathname capacity");
_Static_assert(sizeof(dev_t) == 8 && sizeof(ino_t) == 8, "stat identity words");
#endif
_Static_assert(EINTR == 4, "authored I/O retry");

static bool address_for(const char *path, struct sockaddr_un *address) {
    size_t size = strlen(path);
    if (!size || size >= sizeof(address->sun_path)) return false;
#if defined(__APPLE__)
    address->sun_len = sizeof(*address);
#endif
    address->sun_family = AF_UNIX;
    memcpy(address->sun_path, path, size);
    return true;
}

static int64_t monotonic(void) {
    struct timespec now;
    if (clock_gettime(CLOCK_MONOTONIC, &now) < 0) return -1;
    return (int64_t)now.tv_sec * INT64_C(1000000000) + now.tv_nsec;
}

static bool wait_ready(int fd, short events, int64_t deadline) {
    struct pollfd item = {.fd = fd, .events = events};
    for (;;) {
        int64_t now = monotonic();
        if (now < 0) return false;
        int64_t left = deadline > now ? deadline - now : 0;
        int64_t millis = left / 1000000 + (left % 1000000 != 0);
        const int ready = poll(&item, 1, millis > INT_MAX ? INT_MAX : (int)millis);
        if (ready > 0) return (item.revents & events) != 0;
        if (ready < 0 && errno != EINTR) return false;
        if (monotonic() >= deadline) return false;
    }
}

#if defined(__APPLE__)
static int prepare_socket(int fd, bool nonblocking) {
    if (fd < 0) return -1;
    const int enabled = 1;
    int flags = fcntl(fd, F_GETFL);
    if (flags >= 0 && fcntl(fd, F_SETFD, FD_CLOEXEC) == 0
        && (!nonblocking || fcntl(fd, F_SETFL, flags | O_NONBLOCK) == 0)
        && setsockopt(fd, SOL_SOCKET, SO_NOSIGPIPE, &enabled, sizeof(enabled)) == 0) {
        return fd;
    }
    int error = errno;
    (void)close(fd);
    errno = error;
    return -1;
}

static int open_socket(void) {
    return prepare_socket(socket(AF_UNIX, SOCK_STREAM, 0), true);
}

static int accept_socket(int fd) {
    return prepare_socket(accept(fd, NULL, NULL), false);
}
#else
static int open_socket(void) {
    return socket(AF_UNIX, SOCK_STREAM | SOCK_CLOEXEC | SOCK_NONBLOCK, 0);
}

static int accept_socket(int fd) {
    return accept4(fd, NULL, NULL, SOCK_CLOEXEC);
}
#endif

static bool make_blocking(int fd) {
    int flags = fcntl(fd, F_GETFL);
    return flags >= 0 && fcntl(fd, F_SETFL, flags & ~O_NONBLOCK) == 0;
}

void scpp_unix_unlink_bound(const char *path, uint64_t device, uint64_t inode) {
    struct stat status;
    if (lstat(path, &status) == 0 && S_ISSOCK(status.st_mode)
        && (uint64_t)status.st_dev == device && status.st_ino == inode) {
        (void)unlink(path);
    }
}

int64_t scpp_unix_listen(const char *path, uint64_t *device, uint64_t *inode) {
    struct sockaddr_un address = {0};
    if (!address_for(path, &address)) return -1;
    int fd = open_socket();
    if (fd < 0) return -1;
    if (bind(fd, (const struct sockaddr *)&address, sizeof(address)) == 0) {
        struct stat status;
        if (lstat(path, &status) == 0 && S_ISSOCK(status.st_mode)) {
            if (chmod(path, 0600) == 0 && listen(fd, SOMAXCONN) == 0) {
                *device = status.st_dev;
                *inode = status.st_ino;
                return fd;
            }
            scpp_unix_unlink_bound(path, status.st_dev, status.st_ino);
        }
    }
    (void)close(fd);
    return -1;
}

int64_t scpp_unix_valid_seconds(double seconds) {
    return __builtin_isfinite(seconds) && seconds >= 0;
}

int64_t scpp_unix_accept(int64_t fd, double seconds) {
    if (!__builtin_isfinite(seconds) || seconds < 0) return -1;
    int64_t now = monotonic();
    if (now < 0) return -1;
    int64_t remaining = INT64_MAX - now;
    double nanoseconds = seconds * 1000000000.0;
    int64_t deadline = INT64_MAX;
    if (nanoseconds < (double)remaining) {
        int64_t rounded = (int64_t)nanoseconds;
        if ((double)rounded < nanoseconds) ++rounded;
        deadline = now + rounded;
    }

    while (wait_ready((int)fd, POLLIN, deadline)) {
        int accepted = accept_socket((int)fd);
        if (accepted >= 0) {
            if (make_blocking(accepted)) return accepted;
            (void)close(accepted);
            return -1;
        }
        if (errno != EINTR && errno != EAGAIN && errno != EWOULDBLOCK) break;
        if (monotonic() >= deadline) break;
    }
    return -1;
}

int64_t scpp_unix_connect(const char *path) {
    struct sockaddr_un address = {0};
    if (!address_for(path, &address)) return -1;
    int fd = open_socket();
    if (fd < 0) return -1;

    bool connected = connect(fd, (const struct sockaddr *)&address, sizeof(address)) == 0;
    if (!connected && errno == EINPROGRESS) {
        int64_t now = monotonic();
        if (now >= 0 && wait_ready(fd, POLLOUT, now + 200000000)) {
            int error;
            socklen_t size = sizeof(error);
            connected = getsockopt(fd, SOL_SOCKET, SO_ERROR, &error, &size) == 0 && !error;
        }
    }
    if (connected && make_blocking(fd)) return fd;
    (void)close(fd);
    return -1;
}

int64_t scpp_unix_receive(int64_t fd, char *bytes, uint64_t capacity) {
    ssize_t size = recv((int)fd, bytes, capacity, 0);
    return size < 0 ? -errno : size;
}

int64_t scpp_unix_send(int64_t fd, const char *bytes, uint64_t size, uint64_t offset) {
#if defined(__APPLE__)
    const int flags = 0; /* SO_NOSIGPIPE was set before the descriptor was published. */
#else
    const int flags = MSG_NOSIGNAL;
#endif
    ssize_t sent = send((int)fd, bytes + offset, size - offset, flags);
    return sent < 0 ? -errno : sent;
}

int64_t scpp_unix_set_timeout(int64_t fd, int64_t seconds) {
    struct timeval duration = {.tv_sec = seconds};
    return setsockopt((int)fd, SOL_SOCKET, SO_RCVTIMEO, &duration, sizeof(duration)) == 0
        && setsockopt((int)fd, SOL_SOCKET, SO_SNDTIMEO, &duration, sizeof(duration)) == 0;
}
