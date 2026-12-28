#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static FILE *original;
static FILE *created;
static int opens;
static int closes;

FILE *fopen(const char *path, const char *mode)
{
    FILE *(*real_open)(const char *, const char *) = dlsym(RTLD_NEXT, "fopen");
    FILE *stream = real_open(path, mode);
    const char *name = strrchr(path, '/');
    if (!name) return stream;
    if (strcmp(name, "/original") == 0) {
        if (opens != 0 || !stream || strcmp(mode, "rb") != 0) abort();
        original = stream;
    } else if (strcmp(name, "/missing") == 0) {
        if (opens != 1 || stream || strcmp(mode, "rb") != 0) abort();
    } else if (strcmp(name, "/created") == 0) {
        if (opens != 2 || closes != 1 || !stream || strcmp(mode, "w+b") != 0) abort();
        created = stream;
    } else {
        return stream;
    }
    ++opens;
    return stream;
}

int fclose(FILE *stream)
{
    int (*real_close)(FILE *) = dlsym(RTLD_NEXT, "fclose");
    if (original && stream == original && closes == 0) {
        original = NULL;
        ++closes;
    } else if (created && stream == created && closes == 1) {
        created = NULL;
        ++closes;
    }
    return real_close(stream);
}

__attribute__((destructor)) static void check_streams(void)
{
    const char *expected = getenv("SCPP_STREAM_TRACE");
    if (!expected || original || created) abort();
    if (strcmp(expected, "lifecycle") == 0) {
        if (opens != 3 || closes != 2) abort();
    } else if (strcmp(expected, "closed") == 0) {
        if (opens != 1 || closes != 1) abort();
    } else if (strcmp(expected, "empty") == 0) {
        if (opens != 0 || closes != 0) abort();
    } else {
        abort();
    }
}
