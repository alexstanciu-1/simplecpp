#define _GNU_SOURCE 1

#include <fcgiapp.h>
#include <limits.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>

_Static_assert(sizeof(int) == 4 && sizeof(void *) == 8, "FastCGI host words");
#ifdef _WIN32
#include "fcgi_windows.h"
#else
#include <errno.h>
#include <fcntl.h>
#include <poll.h>
#include <pthread.h>
#include <sys/socket.h>
#include <sys/stat.h>
#include <sys/un.h>
#include <unistd.h>

#if defined(__APPLE__)
_Static_assert(sizeof(dev_t) == 4 && sizeof(ino_t) == 8, "FastCGI socket identity words");
#else
_Static_assert(sizeof(dev_t) == 8 && sizeof(ino_t) == 8, "FastCGI socket identity words");
#endif

static pthread_once_t init_once = PTHREAD_ONCE_INIT;
static int init_status = -1;

static void initialize(void) {
    init_status = FCGX_Init();
}

static void unlink_bound(const char *path, uint64_t device, uint64_t inode) {
    struct stat status;
    if (lstat(path, &status) == 0 && S_ISSOCK(status.st_mode)
        && (uint64_t)status.st_dev == device && status.st_ino == inode) {
        (void)unlink(path);
    }
}

enum fcgi_listen_failure {
    FCGI_LISTEN_UNAVAILABLE = -1,
    FCGI_LISTEN_INIT = -2,
    FCGI_LISTEN_SOCKET = -3,
    FCGI_LISTEN_BIND = -4,
    FCGI_LISTEN_IDENTITY = -5,
    FCGI_LISTEN_START = -6
};

int64_t scpp_fcgi_host_listen(const char *path, uint64_t *device, uint64_t *inode, int64_t *error) {
    struct sockaddr_un address = {.sun_family = AF_UNIX};
    const size_t size = strlen(path);
    *error = 0;
    if (path[0] != '/' || size >= sizeof(address.sun_path)) return FCGI_LISTEN_UNAVAILABLE;
    if (pthread_once(&init_once, initialize) != 0 || init_status != 0) return FCGI_LISTEN_INIT;
    memcpy(address.sun_path, path, size);
#if defined(__APPLE__)
    address.sun_len = sizeof(address);
    const int fd = socket(AF_UNIX, SOCK_STREAM, 0);
    if (fd >= 0 && fcntl(fd, F_SETFD, FD_CLOEXEC) < 0) {
        *error = errno;
        (void)close(fd);
        return FCGI_LISTEN_SOCKET;
    }
#else
    const int fd = socket(AF_UNIX, SOCK_STREAM | SOCK_CLOEXEC, 0);
#endif
    if (fd < 0) {
        *error = errno;
        return FCGI_LISTEN_SOCKET;
    }
    int64_t failure;
    struct stat status;
    if (bind(fd, (const struct sockaddr *)&address, sizeof(address)) < 0) {
        *error = errno;
        failure = FCGI_LISTEN_BIND;
    } else if (lstat(path, &status) < 0) {
        *error = errno;
        failure = FCGI_LISTEN_IDENTITY;
    } else if (!S_ISSOCK(status.st_mode)) {
        failure = FCGI_LISTEN_UNAVAILABLE;
    } else if (listen(fd, 16) < 0) {
        *error = errno;
        failure = FCGI_LISTEN_START;
        unlink_bound(path, status.st_dev, status.st_ino);
    } else {
        *device = status.st_dev;
        *inode = status.st_ino;
        return fd;
    }
    (void)close(fd);
    return failure;
}

void scpp_fcgi_host_close(int64_t fd, const char *path, uint64_t device, uint64_t inode) {
    (void)close((int)fd);
    unlink_bound(path, device, inode);
}

// A zero result is idle or interrupted. Only an input-ready listener can accept.
int64_t scpp_fcgi_host_ready(int64_t fd, int64_t idle_ms, int64_t *error) {
    *error = 0;
    if (idle_ms < 0 || idle_ms > INT_MAX) return -1;
    struct pollfd item = {.fd = (int)fd, .events = POLLIN};
    const int ready = poll(&item, 1, (int)idle_ms);
    if (ready < 0) {
        const int cause = errno;
        if (cause == EINTR) return 0;
        *error = cause;
        return -1;
    }
    if (ready == 0) return 0;
    return item.revents & POLLIN ? 1 : -1;
}

const char *scpp_fcgi_host_error_text(int64_t error) {
    return strerror((int)error);
}

#endif

struct scpp_fcgi_request {
    FCGX_Request native;
    char body_chunk[8192];
#ifdef _WIN32
    struct fcgi_transport transport;
#endif
};

#ifdef _WIN32
#define ENTER_REQUEST(request) struct fcgi_transport *previous = active; active = &(request)->transport
#define LEAVE_REQUEST() active = previous
#else
#define ENTER_REQUEST(request) ((void)0)
#define LEAVE_REQUEST() ((void)0)
#endif

struct scpp_fcgi_request *scpp_fcgi_host_accept(int64_t fd) {
    struct scpp_fcgi_request *request = malloc(sizeof(*request));
    if (!request) return NULL;
#ifdef _WIN32
    request->transport = (struct fcgi_transport){(SOCKET)fd, INVALID_SOCKET};
    int listener = FCGI_LISTENER;
#else
    int listener = (int)fd;
#endif
    if (FCGX_InitRequest(&request->native, listener, FCGI_FAIL_ACCEPT_ON_INTR) != 0) {
        free(request);
        return NULL;
    }
    ENTER_REQUEST(request);
    int status = FCGX_Accept_r(&request->native);
    if (status != 0) FCGX_Free(&request->native, 1);
    LEAVE_REQUEST();
    if (status != 0) {
        free(request);
        return NULL;
    }
    return request;
}

const char *scpp_fcgi_host_parameter(struct scpp_fcgi_request *request, const char *name) {
    const char *value = FCGX_GetParam(name, request->native.envp);
    return value ? value : "";
}

// The caller enumerates from zero and stops at the first null entry.
const char *scpp_fcgi_host_environment(struct scpp_fcgi_request *request, uint64_t index) {
    const char *entry = request->native.envp ? request->native.envp[index] : NULL;
    return entry ? entry : "";
}

int64_t scpp_fcgi_host_read(struct scpp_fcgi_request *request) {
    FCGX_Stream *input = request->native.in;
    ENTER_REQUEST(request);
    const int size = FCGX_GetStr(request->body_chunk, sizeof(request->body_chunk), input);
    LEAVE_REQUEST();
    if (size <= 0 && FCGX_GetError(input)) return -1;
    return size;
}

const char *scpp_fcgi_host_body(struct scpp_fcgi_request *request) {
    return request->body_chunk;
}

int64_t scpp_fcgi_host_write(struct scpp_fcgi_request *request, const char *bytes, uint64_t size) {
    while (size != 0) {
        const int count = size > INT_MAX ? INT_MAX : (int)size;
        ENTER_REQUEST(request);
        int written = FCGX_PutStr(bytes, count, request->native.out);
        LEAVE_REQUEST();
        if (written != count) return 0;
        bytes += count;
        size -= (uint64_t)count;
    }
    return 1;
}

int64_t scpp_fcgi_host_flush(struct scpp_fcgi_request *request) {
    ENTER_REQUEST(request);
    int result = FCGX_FFlush(request->native.out);
    LEAVE_REQUEST();
    return result;
}

void scpp_fcgi_host_finish(struct scpp_fcgi_request *request) {
    ENTER_REQUEST(request);
    FCGX_Finish_r(&request->native);
    FCGX_Free(&request->native, 1);
    LEAVE_REQUEST();
    free(request);
}
