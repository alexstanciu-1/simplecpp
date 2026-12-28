#define _POSIX_C_SOURCE 200809L
#include <assert.h>
#include <errno.h>
#include <limits.h>
#include <pthread.h>
#include <sched.h>
#include <stdatomic.h>
#include <stdbool.h>
#include <stddef.h>
#include <stdio.h>
#include <stdlib.h>

int __real_main(int, char **);
void *__real_malloc(size_t);
int __real_pthread_create(pthread_t *, const pthread_attr_t *, void *(*)(void *), void *);
int __real_pthread_join(pthread_t, void **);
int __real_pthread_cond_wait(pthread_cond_t *, pthread_mutex_t *);

static pthread_t caller;
static _Atomic unsigned worker_parks;
static _Atomic unsigned allocations;
static unsigned attempts, started, joined, fail_at, allocations_first, allocations_growth;
static void *live_contexts[5];
static bool active, startup_fault;
static _Atomic bool measuring;

void *__wrap_malloc(size_t size)
{
    if (atomic_load_explicit(&measuring, memory_order_relaxed)) {
        const unsigned ordinal = atomic_fetch_add_explicit(&allocations, 1, memory_order_relaxed) + 1;
        if (ordinal == fail_at) return NULL;
    }
    return __real_malloc(size);
}

int __wrap_pthread_create(pthread_t *thread, const pthread_attr_t *attr, void *(*entry)(void *), void *context)
{
    assert(pthread_equal(caller, pthread_self()));
    assert(++attempts <= 6 && !attr);
    if (attempts == 1) allocations_first = atomic_load_explicit(&allocations, memory_order_relaxed);
    if (startup_fault && attempts == 2) {
        *thread = ULONG_MAX;
        return EAGAIN;
    }
    if (started == 2 && !allocations_growth) {
        allocations_growth = atomic_load_explicit(&allocations, memory_order_relaxed);
    }
    const int status = __real_pthread_create(thread, attr, entry, context);
    if (!status) {
        assert(started < sizeof live_contexts / sizeof *live_contexts);
        for (unsigned i = 0; i < started; ++i) assert(context != live_contexts[i]);
        live_contexts[started++] = context;
        // The first sleep worker is deliberately idle before authored admission can publish a lease.
        if (!active && started == 1) {
            while (!atomic_load_explicit(&worker_parks, memory_order_relaxed)) sched_yield();
        }
    }
    return status;
}

int __wrap_pthread_join(pthread_t thread, void **result)
{
    assert(pthread_equal(caller, pthread_self()));
    assert(!result);
    const int status = __real_pthread_join(thread, result);
    if (!status) ++joined;
    return status;
}

int __wrap_pthread_cond_wait(pthread_cond_t *condition, pthread_mutex_t *mutex)
{
    assert(!active);
    if (!pthread_equal(caller, pthread_self())) {
        atomic_fetch_add_explicit(&worker_parks, 1, memory_order_relaxed);
    }
    return __real_pthread_cond_wait(condition, mutex);
}

int __wrap_main(int count, char **argv)
{
    caller = pthread_self();
    active = count % 2 == 0;
    startup_fault = count >= 3 && count <= 6;
    const char *fault = getenv("SCPP_WORKER_PROOF_FAIL_ALLOCATION");
    if (fault) fail_at = strtoul(fault, NULL, 10);
    atomic_store_explicit(&measuring, true, memory_order_relaxed);
    const int status = __real_main(count, argv);
    atomic_store_explicit(&measuring, false, memory_order_relaxed);
    assert(joined == started);
    const unsigned parks = atomic_load_explicit(&worker_parks, memory_order_relaxed);
    assert(active ? parks == 0 : !started || parks > 0);
    fprintf(stderr, "attempts=%u started=%u joined=%u parks=%u alloc_before_start=%u alloc_before_growth=%u\n",
            attempts, started, joined, parks, allocations_first, allocations_growth);
    return status;
}
