#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>

static unsigned stdout_flushes;
static unsigned stderr_flushes;

int fclose(FILE *stream) {
    int (*native_close)(FILE *) = dlsym(RTLD_NEXT, "fclose");
    if (stream == stdin || stream == stdout || stream == stderr) abort();
    return native_close(stream);
}

int fflush(FILE *stream) {
    int (*native_flush)(FILE *) = dlsym(RTLD_NEXT, "fflush");
    if (stream == stdin) abort();
    if (stream == stdout) ++stdout_flushes;
    if (stream == stderr) ++stderr_flushes;
    return native_flush(stream);
}

__attribute__((destructor)) static void verify(void) {
    if (stdout_flushes != 1 || stderr_flushes != 1) abort();
}
