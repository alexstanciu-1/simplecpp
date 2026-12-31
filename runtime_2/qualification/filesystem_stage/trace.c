#define _GNU_SOURCE 1
#include <dlfcn.h>
#include <errno.h>
#include <fcntl.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/stat.h>
#include <unistd.h>

extern void *__libc_malloc(size_t size);
static int active = -1;
static int retired = -1;
static unsigned allocation;
static char reserved[8192];
#define NOTE(s) write(STDERR_FILENO, s "\n", sizeof(s "\n") - 1)

void *malloc(size_t size) {
    if (allocation && --allocation == 0) {
        errno = ENOMEM;
        NOTE("malloc fault");
        return NULL;
    }
    return __libc_malloc(size);
}

int mkostemp(char *path, int flags) {
    int (*real)(char *,int) = dlsym(RTLD_NEXT,"mkostemp");
    const char *fault = getenv("STAGE_RESERVE_ERRNO");
    int fd = fault ? -1 : real(path,flags);
    int saved = fault ? atoi(fault) : errno;
    if (fd >= 0) {
        active = fd;
        struct stat info;
        if (strlen(path) >= sizeof(reserved) || fstat(fd,&info)) abort();
        strcpy(reserved,path);
        dprintf(STDERR_FILENO,"reserved:cloexec=%d:mode=%03o:size=%ld\n",
                !!(fcntl(fd,F_GETFD)&FD_CLOEXEC),(unsigned)(info.st_mode&0777),(long)info.st_size);
    } else {
        NOTE("reservation failed");
    }
    errno = saved;
    return fd;
}

int close(int fd) {
    int (*real)(int) = dlsym(RTLD_NEXT,"close");
    int result = real(fd);
    int saved = errno;
    if (fd == retired && fd >= 0) {
        if (result != 0 && saved == EBADF) NOTE("duplicate close");
        retired = -1;
    }
    if (fd == active) {
        if (result != 0 || fcntl(fd, F_GETFD) != -1 || errno != EBADF) abort();
        active = -1;
        retired = fd;
        NOTE("closed");
        if (getenv("STAGE_CLOSE_FAULT")) {
            NOTE("close fault");
            errno = EIO;
            return -1;
        }
        const char *fault = getenv("STAGE_ALLOC_AFTER_CLOSE");
        if (fault) allocation = (unsigned)atoi(fault);
    }
    errno = saved;
    return result;
}

int unlink(const char *path) {
    int (*real)(const char *) = dlsym(RTLD_NEXT,"unlink");
    if (reserved[0] && strcmp(path,reserved) == 0) {
        NOTE("rollback unlink");
        if (getenv("STAGE_UNLINK_FAULT")) {
            NOTE("unlink fault");
            errno = EACCES;
            return -1;
        }
    }
    return real(path);
}
