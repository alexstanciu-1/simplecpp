#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static FILE *tracked;
static unsigned writes;
static unsigned queries;
static unsigned flushes;
static unsigned closes;

static int mode_is(const char *mode) {
    const char *selected = getenv("SCPP_STREAM_WRITE_PROBE");
    return selected && strcmp(selected, mode) == 0;
}

FILE *fopen(const char *path, const char *mode) {
    FILE *(*native_open)(const char *, const char *) = dlsym(RTLD_NEXT, "fopen");
    FILE *stream = native_open(path, mode);
    const char *name = strrchr(path, '/');
    if (name && strcmp(name, "/write-observed") == 0) {
        if (tracked || !stream || strcmp(mode, "wb") != 0) abort();
        tracked = stream;
    }
    return stream;
}

size_t fwrite(const void *bytes, size_t width, size_t length, FILE *stream) {
    size_t (*native_write)(const void *, size_t, size_t, FILE *) = dlsym(RTLD_NEXT, "fwrite");
    if (tracked && stream == tracked) {
        if (writes++ || width != 1 || length != (mode_is("empty") ? 0 : 3)) abort();
        if (length && memcmp(bytes, "A\0B", length) != 0) abort();
        if (mode_is("zero") || mode_is("error")) return 0;
        if (mode_is("short")) length = 2;
    }
    return native_write(bytes, width, length, stream);
}

int ferror(FILE *stream) {
    int (*native_error)(FILE *) = dlsym(RTLD_NEXT, "ferror");
    if (tracked && stream == tracked) {
        ++queries;
        return mode_is("error");
    }
    return native_error(stream);
}

int fflush(FILE *stream) {
    int (*native_flush)(FILE *) = dlsym(RTLD_NEXT, "fflush");
    if (tracked && stream == tracked) {
        ++flushes;
        if (mode_is("flush-error")) return EOF;
    }
    return native_flush(stream);
}

int fclose(FILE *stream) {
    int (*native_close)(FILE *) = dlsym(RTLD_NEXT, "fclose");
    if (tracked && stream == tracked) {
        ++closes;
        tracked = NULL;
    }
    return native_close(stream);
}

__attribute__((destructor)) static void verify(void) {
    if (mode_is("guard")) {
        if (writes || queries || flushes || closes != 1 || tracked) abort();
        return;
    }
    if (writes != 1 || queries != ((mode_is("zero") || mode_is("error")) ? 2 : 1)
        || flushes != 1 || closes != 1 || tracked) abort();
}
