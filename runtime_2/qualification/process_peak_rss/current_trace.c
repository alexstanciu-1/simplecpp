#define _GNU_SOURCE 1

#include <dlfcn.h>
#include <errno.h>
#include <stdarg.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

static FILE *sample_stream;
static size_t observed;

__attribute__((constructor))
static void unbuffer_output(void) {
    if (setvbuf(stdout, NULL, _IONBF, 0) != 0) _Exit(70);
}

static ssize_t read_sample(void *cookie, char *out, size_t count) {
    const char *bytes = cookie;
    const size_t remaining = strlen(bytes) - observed;
    if (remaining == 0) {
        const int error = getenv("CURRENT_READ_ERROR") != NULL;
        fprintf(stderr, "read:%s\n", error ? "EIO" : "EOF");
        if (error) {
            errno = EIO;
            return -1;
        }
        return 0;
    }
    const size_t read = count < remaining ? count : remaining;
    memcpy(out, bytes + observed, read);
    observed += read;
    fprintf(stderr, "read:%zu\n", read);
    return (ssize_t)read;
}

static int close_sample(void *cookie) {
    (void)cookie;
    fputs("release\n", stderr);
    if (getenv("CURRENT_CLOSE_ERROR")) {
        errno = EIO;
        return -1;
    }
    return 0;
}

FILE *fopen(const char *path, const char *mode) {
    if (strcmp(path, "/proc/self/statm")) {
        FILE *(*host)(const char *, const char *) = dlsym(RTLD_NEXT, "fopen");
        return host(path, mode);
    }

    if (write(STDOUT_FILENO, "H", 1) != 1) _Exit(71);
    fprintf(stderr, "open:%s\n", mode);
    const char *failure = getenv("CURRENT_OPEN_ERROR");
    if (failure) {
        errno = atoi(failure);
        return NULL;
    }
    char *bytes = getenv("CURRENT_SAMPLE");
    if (bytes == NULL) _Exit(72);
    observed = 0;
    cookie_io_functions_t callbacks = {.read = read_sample, .close = close_sample};
    sample_stream = fopencookie(bytes, mode, callbacks);
    if (sample_stream == NULL) _Exit(73);
    return sample_stream;
}

long sysconf(int selector) {
    if (selector != _SC_PAGESIZE) {
        long (*host)(int) = dlsym(RTLD_NEXT, "sysconf");
        return host(selector);
    }
    fprintf(stderr, "page:%d\n", selector);
    const char *value = getenv("CURRENT_PAGESIZE");
    return value ? strtol(value, NULL, 10) : 4096;
}

int __isoc99_fscanf(FILE *file, const char *format, ...) {
    if (file != sample_stream || strcmp(format, "%*s %lld")) _Exit(74);
    va_list args;
    va_start(args, format);
    long long *pages = va_arg(args, long long *);
    va_end(args);
    int (*host)(FILE *, const char *, ...) = dlsym(RTLD_NEXT, "__isoc99_fscanf");
    const int assigned = host(file, format, pages);
    fprintf(stderr, "scan:%d:%lld:ferror=%d\n", assigned, assigned == 1 ? *pages : 0, ferror(file) != 0);
    return assigned;
}

int fclose(FILE *file) {
    int (*host)(FILE *) = dlsym(RTLD_NEXT, "fclose");
    if (file != sample_stream) return host(file);
    sample_stream = NULL;
    const int status = host(file);
    fprintf(stderr, "close:%d\n", status);
    return status;
}
