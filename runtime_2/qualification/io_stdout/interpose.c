#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static int writes;
static int errors;

size_t fwrite(const void *data, size_t width, size_t count, FILE *file)
{
    size_t (*real_write)(const void *, size_t, size_t, FILE *) = dlsym(RTLD_NEXT, "fwrite");
    if (file != stdout) return real_write(data, width, count, file);
    if (width != 1) abort();
    switch (++writes) {
    case 1:
        if (count != 4 || memcmp(data, "A\0B\xff", 4)) abort();
        return real_write(data, width, 2, file);
    case 2:
        if (count != 0) abort();
        return 0;
    case 3:
        if (count != 4 || memcmp(data, "zero", 4)) abort();
        return 0;
    case 4:
        if (count != 5 || memcmp(data, "error", 5)) abort();
        return 0;
    default:
        abort();
    }
}

int ferror(FILE *file)
{
    int (*real_error)(FILE *) = dlsym(RTLD_NEXT, "ferror");
    if (file != stdout) return real_error(file);
    ++errors;
    if (writes != errors + 2) abort();
    return writes == 4;
}

__attribute__((destructor)) static void check_calls(void)
{
    if (writes != 4 || errors != 2) abort();
}
