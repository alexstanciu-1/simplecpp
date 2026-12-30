#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

extern void *__libc_malloc(size_t size);

static FILE *tracked;
static unsigned reads;
static unsigned queries;
static unsigned closes;
static unsigned allocation_denials;

static int mode_is(const char *mode) {
    const char *selected = getenv("SCPP_STREAM_READ_PROBE");
    return selected && strcmp(selected, mode) == 0;
}

void *malloc(size_t size) {
    if (tracked && size == 128 && mode_is("allocation")) {
        ++allocation_denials;
        return NULL;
    }
    return __libc_malloc(size);
}

FILE *fopen(const char *path, const char *mode) {
    FILE *(*native_open)(const char *, const char *) = dlsym(RTLD_NEXT, "fopen");
    FILE *stream = native_open(path, mode);
    const char *name = strrchr(path, '/');
    if (name && strcmp(name, "/read-observed") == 0) {
        if (tracked || !stream || strcmp(mode, "rb") != 0) abort();
        tracked = stream;
    }
    return stream;
}

size_t fread(void *bytes, size_t width, size_t length, FILE *stream) {
    size_t (*native_read)(void *, size_t, size_t, FILE *) = dlsym(RTLD_NEXT, "fread");
    if (tracked && stream == tracked) {
        if (reads++ || width != 1 || length != (mode_is("empty") ? 0 : 127)) abort();
        if (mode_is("zero") || mode_is("error")) return 0;
        if (mode_is("short")) length = 2;
    }
    return native_read(bytes, width, length, stream);
}

int ferror(FILE *stream) {
    int (*native_error)(FILE *) = dlsym(RTLD_NEXT, "ferror");
    if (tracked && stream == tracked) {
        ++queries;
        return mode_is("error") || mode_is("short");
    }
    return native_error(stream);
}

int fclose(FILE *stream) {
    int (*native_close)(FILE *) = dlsym(RTLD_NEXT, "fclose");
    if (tracked && stream == tracked) {
        tracked = NULL;
        ++closes;
    }
    return native_close(stream);
}

__attribute__((destructor)) static void verify(void) {
    if (tracked || closes != 1) abort();
    if (mode_is("allocation")) {
        if (reads || queries || allocation_denials != 1) abort();
    } else if (reads != 1 || queries != ((mode_is("zero") || mode_is("error")) ? 2 : 1)) {
        abort();
    }
}
