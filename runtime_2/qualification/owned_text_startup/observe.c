#include <stddef.h>
#include <stdlib.h>
#include <unistd.h>

static void *live[40];
static unsigned calls;
extern void *__real_malloc(size_t size);
extern void __real_free(void *allocated);

static void mark(char event, unsigned index) {
    char message[4] = {event, '0' + (char)(index / 10), '0' + (char)(index % 10), '|'};
    (void)write(2, message, sizeof(message));
}

void *__wrap_malloc(size_t size) {
    const char *deny = getenv("SCPP_STARTUP_DENY");
    unsigned next = ++calls;
    if (next >= sizeof(live) / sizeof(*live)) _Exit(99);
    if (deny && (unsigned)strtoul(deny, NULL, 10) == next) {
        mark('!', next);
        return NULL;
    }
    void *result = __real_malloc(size);
    if (result != NULL) {
        live[next] = result;
        mark('+', next);
    }
    return result;
}

void __wrap_free(void *allocated) {
    if (allocated != NULL) {
        unsigned index = 1;
        while (index <= calls && live[index] != allocated) ++index;
        if (index > calls) _Exit(98);
        live[index] = NULL;
        mark('-', index);
    }
    __real_free(allocated);
}

__attribute__((destructor))
static void verify_retirement(void) {
    for (unsigned index = 1; index <= calls; ++index) {
        if (live[index] != NULL) _Exit(97);
    }
}
