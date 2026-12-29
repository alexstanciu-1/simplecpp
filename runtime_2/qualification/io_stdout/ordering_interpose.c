#define _GNU_SOURCE
#include <dlfcn.h>
#include <poll.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static int flushes;
static int short_writes;

__attribute__((constructor)) static void expose_destructor_output(void)
{
    if (getenv("SCPP_SHORT_DESTRUCTOR_WORD") && setvbuf(stdout, NULL, _IONBF, 0) != 0) abort();
}

size_t fwrite(const void *data, size_t width, size_t count, FILE *file)
{
    size_t (*real_write)(const void *, size_t, size_t, FILE *) = dlsym(RTLD_NEXT, "fwrite");
    if (file == stdout && width == 1 && count == 6
        && ((getenv("SCPP_FORCE_SHORT_ECHO") && memcmp(data, "broken", 6) == 0)
            || (getenv("SCPP_SHORT_DESTRUCTOR_WORD") && memcmp(data, "123456", 6) == 0))) {
        if (++short_writes != 1) abort();
        return real_write(data, width, 2, file);
    }
    return real_write(data, width, count, file);
}

int fflush(FILE *file)
{
    int (*real_flush)(FILE *) = dlsym(RTLD_NEXT, "fflush");
    const char *read_end = getenv("SCPP_STDOUT_READ_END");
    if (!read_end || file != stdout) return real_flush(file);
    if (++flushes != 1) abort();
    struct pollfd read_pipe = {.fd = atoi(read_end), .events = POLLIN};
    if (poll(&read_pipe, 1, 0) != 0) abort();
    int status = real_flush(file);
    if (status || poll(&read_pipe, 1, 0) != 1 || !(read_pipe.revents & POLLIN)) abort();
    return status;
}

__attribute__((destructor)) static void check_calls(void)
{
    if (getenv("SCPP_FORCE_SHORT_ECHO") && short_writes != 1) abort();
    if (getenv("SCPP_STDOUT_READ_END") && flushes != 1) abort();
}
