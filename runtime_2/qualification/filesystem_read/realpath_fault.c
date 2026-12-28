#define _GNU_SOURCE 1
#include <errno.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

void *__real_malloc(size_t size);
void __real_free(void *pointer);
char *__real_realpath(const char *path, char *buffer);

static char *resolution;
static int fail_copy;

char *__wrap_realpath(const char *path, char *buffer) {
    const char *fault = getenv("R2_REALPATH_FAULT");
    if (buffer || strcmp(fault, "nul") == 0) {
        abort();
    }
    if (strcmp(fault, "enomem") == 0 || strcmp(fault, "eacces") == 0) {
        errno = strcmp(fault, "enomem") == 0 ? ENOMEM : EACCES;
        return NULL;
    }
    resolution = __real_realpath(path, buffer);
    fail_copy = resolution && strcmp(fault, "copy") == 0;
    return resolution;
}

void *__wrap_malloc(size_t size) {
    if (fail_copy) {
        fail_copy = 0;
        errno = ENOMEM;
        return NULL;
    }
    return __real_malloc(size);
}

void __wrap_free(void *pointer) {
    if (pointer && pointer == resolution) {
        static const char message[] = "raw path freed\n";
        resolution = NULL;
        write(STDERR_FILENO, message, sizeof(message) - 1);
    }
    __real_free(pointer);
}
