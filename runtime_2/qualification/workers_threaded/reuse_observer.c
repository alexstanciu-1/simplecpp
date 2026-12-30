#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <pthread.h>
#include <sched.h>
#include <stdatomic.h>
#include <stdio.h>
#include <stdlib.h>

// Observe only the installed executable. The worker archive itself uses libc.
static unsigned starts;
static _Atomic unsigned waits;

int pthread_create(pthread_t *thread, const pthread_attr_t *attr, void *(*entry)(void *), void *context)
{
    typedef int (*native_create)(pthread_t *, const pthread_attr_t *, void *(*)(void *), void *);
    native_create create = (native_create)dlsym(RTLD_NEXT, "pthread_create");
    if (!create) abort();
    if (++starts == 2 && getenv("SCPP_POOL_DENY_SECOND_START")) {
        fprintf(stderr, "denied %u\n", starts);
        return EAGAIN;
    }
    const int status = create(thread, attr, entry, context);
    if (!status) {
        fprintf(stderr, "started %lu\n", (unsigned long)*thread);
        if (starts == 1 && getenv("SCPP_POOL_EXPECT_PARK")) {
            while (!atomic_load_explicit(&waits, memory_order_relaxed)) sched_yield();
        }
    }
    return status;
}

int pthread_join(pthread_t thread, void **result)
{
    typedef int (*native_join)(pthread_t, void **);
    native_join join = (native_join)dlsym(RTLD_NEXT, "pthread_join");
    if (!join) abort();
    const int status = join(thread, result);
    if (!status) fprintf(stderr, "joined %lu\n", (unsigned long)thread);
    return status;
}

int pthread_cond_wait(pthread_cond_t *condition, pthread_mutex_t *mutex)
{
    typedef int (*native_wait)(pthread_cond_t *, pthread_mutex_t *);
    native_wait wait = (native_wait)dlsym(RTLD_NEXT, "pthread_cond_wait");
    if (!wait) abort();
    if (!atomic_fetch_add_explicit(&waits, 1, memory_order_relaxed)) {
        fputs("parked\n", stderr);
    }
    return wait(condition, mutex);
}
