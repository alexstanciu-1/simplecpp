#define _GNU_SOURCE
#include <errno.h>
#include <stddef.h>
#include <stdlib.h>
#include <unistd.h>

extern void *__libc_malloc(size_t size);
extern void __libc_free(void *address);

static void *live[64];
static size_t observed;
static size_t denied;

void *malloc(size_t size)
{
    const char *fault = getenv("SCPP_VECTOR_ALLOC_AT");
    if (++observed == (fault ? strtoul(fault, NULL, 10) : 0)) {
        denied = size;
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
    for (size_t index = 0; index < sizeof(live) / sizeof(*live); ++index) {
        unsettled += live[index] != NULL;
    }
    const size_t report[] = {observed, denied, unsettled};
    (void)write(STDERR_FILENO, report, sizeof(report));
}
