#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static FILE *tracked;
static unsigned seeks;
static unsigned clears;
static unsigned closes;

FILE *fopen(const char *path, const char *mode) {
    FILE *(*native_open)(const char *, const char *) = dlsym(RTLD_NEXT, "fopen");
    FILE *stream = native_open(path, mode);
    const char *name = strrchr(path, '/');
    if (name && strcmp(name, "/seek-observed") == 0) {
        if (tracked || !stream || strcmp(mode, "rb") != 0) abort();
        tracked = stream;
        while (fgetc(stream) != EOF) {}
        if (!feof(stream)) abort();
    }
    return stream;
}

int fseek(FILE *stream, long offset, int origin) {
    int (*native_seek)(FILE *, long, int) = dlsym(RTLD_NEXT, "fseek");
    if (tracked && stream == tracked) {
        ++seeks;
        if (seeks == 1) {
            if (offset != -1 || origin != SEEK_SET) abort();
            errno = EINVAL;
            return -1;
        }
        if (seeks != 2 || offset != 0 || origin != SEEK_SET) abort();
    }
    return native_seek(stream, offset, origin);
}

void clearerr(FILE *stream) {
    void (*native_clear)(FILE *) = dlsym(RTLD_NEXT, "clearerr");
    if (tracked && stream == tracked) {
        if (seeks != 2 || clears++) abort();
    }
    native_clear(stream);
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
    if (seeks != 2 || clears != 1 || closes != 1 || tracked) abort();
}
