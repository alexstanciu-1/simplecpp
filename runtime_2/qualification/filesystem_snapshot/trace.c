#define _GNU_SOURCE 1

#include <errno.h>
#include <fcntl.h>
#include <stdarg.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/stat.h>
#include <unistd.h>

extern int __real_lstat(const char *, struct stat *);
extern int __real_open(const char *, int, ...);
extern int __real_fstat(int, struct stat *);
extern ssize_t __real_read(int, void *, size_t);
extern int __real_close(int);
extern void *__real_malloc(size_t);
extern void __real_free(void *);

static int subject_fd = -1;
static unsigned path_checks, fd_checks, reads;
static unsigned alloc_phase, alloc_count;
static void *earlier_allocation;
static int denied;

static int scenario(const char *name) {
    const char *selected = getenv("SNAPSHOT_SCENARIO");
    return selected && !strcmp(selected, name);
}

static int watched(const char *path) {
    const char *selected = getenv("SNAPSHOT_PATH");
    return selected && !strcmp(selected, path);
}

static void replace(void) {
    const char *path = getenv("SNAPSHOT_PATH");
    if (rename("replacement", path) != 0) _Exit(70);
}

int __wrap_lstat(const char *path, struct stat *info) {
    if (!watched(path)) return __real_lstat(path, info);
    fprintf(stderr, "L%u\n", ++path_checks);
    if ((path_checks == 1 && scenario("initial-lstat-error")) ||
        (path_checks == 2 && scenario("final-lstat-error"))) {
        errno = EIO;
        return -1;
    }
    return __real_lstat(path, info);
}

int __wrap_open(const char *path, int flags, ...) {
    int mode = 0;
    if (flags & O_CREAT) {
        va_list args;
        va_start(args, flags);
        mode = va_arg(args, int);
        va_end(args);
    }
    if (!watched(path)) return __real_open(path, flags, mode);
    fprintf(stderr, "O:%x\n", flags);
    if (scenario("replace-before-open") || scenario("symlink-before-open")) replace();
    if (scenario("open-error")) {
        errno = EACCES;
        return -1;
    }
    subject_fd = __real_open(path, flags, mode);
    return subject_fd;
}

int __wrap_fstat(int fd, struct stat *info) {
    if (fd != subject_fd) return __real_fstat(fd, info);
    fprintf(stderr, "F%u\n", ++fd_checks);
    if ((fd_checks == 1 && scenario("opened-fstat-error")) ||
        (fd_checks == 2 && scenario("final-fstat-error"))) {
        errno = EIO;
        return -1;
    }
    return __real_fstat(fd, info);
}

ssize_t __wrap_read(int fd, void *out, size_t count) {
    if (fd != subject_fd) return __real_read(fd, out, count);
    fprintf(stderr, "R%u:%zu\n", ++reads, count);
    if (reads == 1 && (scenario("eintr") || scenario("eintr-shrink") || scenario("read-error"))) {
        errno = scenario("read-error") ? EIO : EINTR;
        return -1;
    }
    if (reads == 1 && scenario("replace-during-read")) replace();
    if (reads == 1 && scenario("grow-during-read")) {
        const int mutation = __real_open(getenv("SNAPSHOT_PATH"), O_WRONLY | O_APPEND);
        if (mutation < 0 || write(mutation, "extra bytes", 11) != 11 || __real_close(mutation) != 0) _Exit(71);
    }
    if ((reads == 1 && scenario("shrink-during-read")) || (reads == 2 && scenario("eintr-shrink"))) {
        if (truncate(getenv("SNAPSHOT_PATH"), 2) != 0) _Exit(72);
    }
    const ssize_t result = __real_read(fd, out, count);
    if (result > 0) alloc_phase = 1;
    return result;
}

int __wrap_close(int fd) {
    if (fd != subject_fd) return __real_close(fd);
    fprintf(stderr, "C\n");
    const int status = __real_close(fd);
    if (status != 0 || fcntl(fd, F_GETFD) != -1 || errno != EBADF) _Exit(73);
    subject_fd = -1;
    alloc_phase = 2;
    const char *cleanup = getenv("SNAPSHOT_FAIL_CLEANUP");
    if (cleanup && !strcmp(cleanup, "1")) {
        errno = EACCES;
        return -1;
    }
    if (scenario("close-error")) {
        errno = EIO;
        return -1;
    }
    return status;
}

void *__wrap_malloc(size_t size) {
    const char *phase = getenv("SNAPSHOT_ALLOC_PHASE");
    const char *ordinal = getenv("SNAPSHOT_ALLOC_COUNT");
    if (!phase || !ordinal || !alloc_phase || alloc_phase != (unsigned)atoi(phase)) {
        void *result = __real_malloc(size);
        if (phase && atoi(phase) == 2 && alloc_phase == 1) earlier_allocation = result;
        return result;
    }
    if (++alloc_count == (unsigned)atoi(ordinal)) {
        denied = 1;
        fputs("A\n", stderr);
        return NULL;
    }
    void *result = __real_malloc(size);
    if (!denied && alloc_phase == 1) earlier_allocation = result;
    return result;
}

void __wrap_free(void *pointer) {
    if (pointer && pointer == earlier_allocation) {
        earlier_allocation = NULL;
        if (denied) fputs("D\n", stderr);
    }
    __real_free(pointer);
}
