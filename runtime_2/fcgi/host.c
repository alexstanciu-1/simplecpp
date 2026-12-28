#define _GNU_SOURCE 1

#include <errno.h>
#include <fcgiapp.h>
#include <limits.h>
#include <poll.h>
#include <pthread.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>
#include <sys/socket.h>
#include <sys/stat.h>
#include <sys/un.h>
#include <unistd.h>

_Static_assert(sizeof(int) == 4 && sizeof(void *) == 8, "FastCGI host is Linux LP64");
_Static_assert(sizeof(dev_t) == 8 && sizeof(ino_t) == 8, "FastCGI socket identity words");

static pthread_once_t init_once = PTHREAD_ONCE_INIT;
static int init_status = -1;

static void initialize(void) {
    init_status = FCGX_Init();
}

static void unlink_bound(const char *path, uint64_t device, uint64_t inode) {
    struct stat status;
    if (lstat(path, &status) == 0 && S_ISSOCK(status.st_mode)
        && status.st_dev == device && status.st_ino == inode) {
        (void)unlink(path);
    }
}

int64_t scpp_fcgi_host_listen(const char *path, uint64_t *device, uint64_t *inode) {
    struct sockaddr_un address = {.sun_family = AF_UNIX};
    const size_t size = strlen(path);
    if (path[0] != '/' || size >= sizeof(address.sun_path)) return -1;
    if (pthread_once(&init_once, initialize) != 0 || init_status != 0) return -1;
    memcpy(address.sun_path, path, size);
    const int fd = socket(AF_UNIX, SOCK_STREAM | SOCK_CLOEXEC, 0);
    if (fd < 0) return -1;
    if (bind(fd, (const struct sockaddr *)&address, sizeof(address)) == 0) {
        struct stat status;
        if (lstat(path, &status) == 0 && S_ISSOCK(status.st_mode)) {
            if (listen(fd, 16) == 0) {
                *device = status.st_dev;
                *inode = status.st_ino;
                return fd;
            }
            unlink_bound(path, status.st_dev, status.st_ino);
        }
    }
    (void)close(fd);
    return -1;
}

void scpp_fcgi_host_close(int64_t fd, const char *path, uint64_t device, uint64_t inode) {
    (void)close((int)fd);
    unlink_bound(path, device, inode);
}

// A zero result is idle or interrupted. Only an input-ready listener can accept.
int64_t scpp_fcgi_host_ready(int64_t fd, int64_t idle_ms) {
    if (idle_ms < 0 || idle_ms > INT_MAX) return -1;
    struct pollfd item = {.fd = (int)fd, .events = POLLIN};
    const int ready = poll(&item, 1, (int)idle_ms);
    if (ready == 0 || (ready < 0 && errno == EINTR)) return 0;
    if (ready > 0 && (item.revents & POLLIN)) return 1;
    return -1;
}

FCGX_Request *scpp_fcgi_host_accept(int64_t fd) {
    FCGX_Request *request = malloc(sizeof(*request));
    if (!request) return NULL;
    if (FCGX_InitRequest(request, (int)fd, FCGI_FAIL_ACCEPT_ON_INTR) != 0) {
        free(request);
        return NULL;
    }
    if (FCGX_Accept_r(request) != 0) {
        FCGX_Free(request, 1);
        free(request);
        return NULL;
    }
    return request;
}

const char *scpp_fcgi_host_parameter(FCGX_Request *request, const char *name) {
    return FCGX_GetParam(name, request->envp);
}

// The caller enumerates from zero and stops at the first null entry.
const char *scpp_fcgi_host_environment(FCGX_Request *request, uint64_t index) {
    return request->envp ? request->envp[index] : NULL;
}

int64_t scpp_fcgi_host_read(FCGX_Request *request, char *bytes, uint64_t capacity) {
    if (capacity > INT_MAX) capacity = INT_MAX;
    const int size = FCGX_GetStr(bytes, (int)capacity, request->in);
    if (size <= 0 && FCGX_GetError(request->in)) return -1;
    return size;
}

int64_t scpp_fcgi_host_write(FCGX_Request *request, const char *bytes, uint64_t size) {
    if (size > INT_MAX) size = INT_MAX;
    return FCGX_PutStr(bytes, (int)size, request->out);
}

int64_t scpp_fcgi_host_flush(FCGX_Request *request) {
    return FCGX_FFlush(request->out);
}

void scpp_fcgi_host_finish(FCGX_Request *request) {
    FCGX_Finish_r(request);
    FCGX_Free(request, 1);
    free(request);
}
