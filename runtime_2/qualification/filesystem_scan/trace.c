#define _GNU_SOURCE 1
#include <dirent.h>
#include <dlfcn.h>
#include <errno.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

extern void *__libc_malloc(size_t size);
static DIR *active;
static int remaining;
static int seen;

#define MARK(s) write(STDERR_FILENO, s "\n", sizeof(s "\n") - 1)

void *malloc(size_t size) {
    if (remaining > 0 && --remaining == 0) {
        errno = ENOMEM;
        MARK("malloc fault");
        return NULL;
    }
    return __libc_malloc(size);
}

DIR *opendir(const char *path) {
    DIR *(*real)(const char *) = dlsym(RTLD_NEXT, "opendir");
    const char *fault = getenv("SCAN_OPEN_ERRNO");
    DIR *opened = fault ? NULL : real(path);
    int saved = fault ? atoi(fault) : errno;
    if (opened) active = opened;
    if (opened) { MARK("opened"); } else { MARK("open failed"); }
    errno = saved;
    return opened;
}

struct dirent *readdir(DIR *dir) {
    struct dirent *(*real)(DIR *) = dlsym(RTLD_NEXT, "readdir");
    const char *read = getenv("SCAN_READ_AFTER");
    if (dir == active && read && seen == atoi(read)) {
        MARK("read fault");
        errno = EIO;
        return NULL;
    }
    struct dirent *item = real(dir);
    if (dir == active && item && strcmp(item->d_name, ".") && strcmp(item->d_name, "..")) {
        ++seen;
        if (seen == 1) {
            const char *allocate = getenv("SCAN_ALLOC_AT");
            if (allocate) remaining = atoi(allocate);
        }
    }
    return item;
}

int closedir(DIR *dir) {
    int (*real)(DIR *) = dlsym(RTLD_NEXT, "closedir");
    int ours = dir == active;
    int status = real(dir);
    int saved = errno;
    if (ours) {
        active = NULL;
        MARK("closed");
        if (getenv("SCAN_CLOSE_FAIL")) {
            MARK("close fault");
            status = -1;
            saved = EBADF; // Distinct from the injected read error.
        }
    }
    errno = saved;
    return status;
}
