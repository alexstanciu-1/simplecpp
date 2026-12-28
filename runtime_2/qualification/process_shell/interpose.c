#define _POSIX_C_SOURCE 200809L
#include <errno.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

void *__libc_malloc(size_t size);
static int opaque;
static const char *mode;
static unsigned opens, reads, status_queries, closes;
static int deny_allocation;

__attribute__((constructor)) static void select_case(void) {
    mode = getenv("SCPP_SHELL_TRACE");
    if (!mode) _exit(80);
}

static int selected(const char *test) {
    return !strcmp(test, mode);
}

static void trace(const char *label) {
    size_t count = strlen(label);
    if (write(STDERR_FILENO, label, count) != (ssize_t)count) _exit(81);
}

static void live(FILE *file) {
    if (file != (FILE *)&opaque || opens != 1 || closes) _exit(82);
}

FILE *popen(const char *command, const char *access) {
    trace("open\n");
    if (selected("validation") || ++opens != 1 || strcmp(access, "re") || strcmp(command, "printf 'fixed command'")) {
        _exit(83);
    }
    if (!selected("open")) return (FILE *)&opaque;
    errno = ENOMEM;
    return NULL;
}

size_t fread(void *result, size_t width, size_t count, FILE *file) {
    live(file);
    if (width != 1 || count != 8192 || ++reads > 2 || status_queries) _exit(84);
    if (selected("read") || reads == 2) {
        trace("read:0\n");
        return 0;
    }
    if (selected("alloc")) {
        memset(result, 'x', count);
        trace("read:8192\n");
        deny_allocation = 1;
        return count;
    }
    memcpy(result, "A\0B", 3);
    trace("read:3\n");
    return 3;
}

int ferror(FILE *file) {
    live(file);
    if (!reads || ++status_queries != 1) _exit(85);
    if (selected("read") || selected("partial")) {
        trace("error:1\n");
        return 1;
    }
    trace("error:0\n");
    return 0;
}

int pclose(FILE *file) {
    live(file);
    ++closes;
    if (selected("close")) {
        trace("close:-1\n");
        errno = ECHILD;
        return -1;
    }
    trace("close:1792\n");
    return 7 << 8;
}

void *malloc(size_t size) {
    if (deny_allocation) {
        deny_allocation = 0;
        trace("alloc:denied\n");
        return NULL;
    }
    return __libc_malloc(size);
}

__attribute__((destructor)) static void verify_lifecycle(void) {
    if (selected("validation")) {
        if (opens || reads || closes || status_queries) _exit(86);
    } else if (opens != 1 || closes != !selected("open")) {
        _exit(87);
    }
}
