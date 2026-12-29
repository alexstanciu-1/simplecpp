#define _GNU_SOURCE
#include <errno.h>
#include <stddef.h>
#include <stdlib.h>
#include <string.h>
#include <sys/syscall.h>
#include <unistd.h>

extern void *__libc_malloc(size_t size);
extern void __libc_free(void *address);

static void *live[1024];
static size_t observed;
static size_t fault;
static size_t denied;
static int armed;

ssize_t write(int fd, const void *input, size_t count)
{
    if (fd == STDOUT_FILENO && count == 4) {
        if (memcmp(input, "ARM|", count) == 0) {
            const char *selected = getenv("SCPP_PROJECTION_ALLOC_AT");
            fault = selected ? strtoul(selected, NULL, 10) : 0;
            armed = 1;
        }
        if (memcmp(input, "GOT|", count) == 0 || memcmp(input, "FIN|", count) == 0) armed = 0;
    }
    return syscall(SYS_write, fd, input, count);
}

void *malloc(size_t size)
{
    if (armed && ++observed == fault) {
        ++denied;
        errno = ENOMEM;
        return NULL;
    }
    void *result = __libc_malloc(size);
    if (result) {
        size_t index = 0;
        while (index < sizeof(live) / sizeof(*live) && live[index]) ++index;
        if (index == sizeof(live) / sizeof(*live)) _Exit(98);
        live[index] = result;
    }
    return result;
}

void free(void *address)
{
    if (address) {
        for (size_t index = 0; index < sizeof(live) / sizeof(*live); ++index) {
            if (live[index] != address) continue;
            live[index] = NULL;
            break;
        }
    }
    __libc_free(address);
}

__attribute__((destructor))
static void finish(void)
{
    size_t unsettled = 0;
    for (size_t index = 0; index < sizeof(live) / sizeof(*live); ++index) unsettled += live[index] != NULL;
    const size_t report[] = {observed, denied, unsettled};
    (void)syscall(SYS_write, STDERR_FILENO, report, sizeof(report));
}
