#define _POSIX_C_SOURCE 200809L
#include <assert.h>
#include <errno.h>
#include <limits.h>
#include <pthread.h>
#include <stdbool.h>
#include <stddef.h>
#include <stdint.h>
#include <stdio.h>
#include <time.h>
#include <unistd.h>

#define IS(expr, type) _Generic((expr), type: 1, default: 0)
_Static_assert(CHAR_BIT == 8 && sizeof(int) == 4 && sizeof(long) == 8 && sizeof(void *) == 8, "LP64");
_Static_assert(IS((pthread_t){0}, unsigned long), "pthread_t must be an unsigned 64-bit word");
_Static_assert(sizeof(pthread_t) == 8 && _Alignof(pthread_t) == 8, "thread storage");
#ifndef SCPP_MUTEX_BYTES
#define SCPP_MUTEX_BYTES 40
#endif
_Static_assert(sizeof(pthread_mutex_t) == SCPP_MUTEX_BYTES && _Alignof(pthread_mutex_t) == 8, "mutex storage");
_Static_assert(sizeof(pthread_cond_t) == 48 && _Alignof(pthread_cond_t) == 8, "condition storage");
_Static_assert(_SC_NPROCESSORS_ONLN == 84, "online selector");
_Static_assert(IS(&sysconf, long (*)(int)), "sysconf");
_Static_assert(IS(&pthread_create, int (*)(pthread_t *, const pthread_attr_t *, void *(*)(void *), void *)), "create");
_Static_assert(IS(&pthread_join, int (*)(pthread_t, void **)), "join");
_Static_assert(IS(&pthread_mutex_init, int (*)(pthread_mutex_t *, const pthread_mutexattr_t *)), "mutex init");
_Static_assert(IS(&pthread_mutex_destroy, int (*)(pthread_mutex_t *)), "mutex destroy");
_Static_assert(IS(&pthread_mutex_lock, int (*)(pthread_mutex_t *)), "mutex lock");
_Static_assert(IS(&pthread_mutex_unlock, int (*)(pthread_mutex_t *)), "mutex unlock");
_Static_assert(IS(&pthread_cond_init, int (*)(pthread_cond_t *, const pthread_condattr_t *)), "condition init");
_Static_assert(IS(&pthread_cond_destroy, int (*)(pthread_cond_t *)), "condition destroy");
_Static_assert(IS(&pthread_cond_wait, int (*)(pthread_cond_t *, pthread_mutex_t *)), "park");
_Static_assert(IS(&pthread_cond_signal, int (*)(pthread_cond_t *)), "signal");
_Static_assert(IS(&pthread_cond_broadcast, int (*)(pthread_cond_t *)), "broadcast");
_Static_assert(IS(&clock_gettime, int (*)(clockid_t, struct timespec *)), "clock sample");
_Static_assert(IS(&clock_nanosleep, int (*)(clockid_t, int, const struct timespec *, struct timespec *)), "clock wait");
_Static_assert(CLOCK_MONOTONIC == 1 && TIMER_ABSTIME == 1 && EINTR == 4, "known clock constants");
_Static_assert(sizeof(struct timespec) == 16 && _Alignof(struct timespec) == 8, "clock sample layout");
_Static_assert(offsetof(struct timespec, tv_sec) == 0 && offsetof(struct timespec, tv_nsec) == 8, "clock sample fields");

extern long online_count(void) __asm__("r2.worker.online_count");
extern int start(pthread_t *out, void *(*entry)(void *), void *context) __asm__("r2.worker.start");
extern int join(pthread_t thread) __asm__("r2.worker.join");
extern int mutex_init(pthread_mutex_t *mutex) __asm__("r2.worker.mutex.init");
extern int mutex_destroy(pthread_mutex_t *mutex) __asm__("r2.worker.mutex.destroy");
extern int mutex_lock(pthread_mutex_t *mutex) __asm__("r2.worker.mutex.lock");
extern int mutex_unlock(pthread_mutex_t *mutex) __asm__("r2.worker.mutex.unlock");
extern int condition_init(pthread_cond_t *condition) __asm__("r2.worker.condition.init");
extern int condition_destroy(pthread_cond_t *condition) __asm__("r2.worker.condition.destroy");
extern int park(pthread_cond_t *condition, pthread_mutex_t *locked) __asm__("r2.worker.park");
extern int wake_one(pthread_cond_t *condition) __asm__("r2.worker.wake_one");
extern int wake_all(pthread_cond_t *condition) __asm__("r2.worker.wake_all");

extern size_t probe_thread_size(void), probe_thread_alignment(void);
extern size_t probe_mutex_size(void), probe_mutex_alignment(void);
extern size_t probe_condition_size(void), probe_condition_alignment(void);

static bool fail_start, fail_join, fail_mutex, fail_condition, fail_park;
static unsigned starts, native_joins;
int __real_pthread_create(pthread_t *, const pthread_attr_t *, void *(*)(void *), void *);
int __real_pthread_join(pthread_t, void **);
int __real_pthread_mutex_init(pthread_mutex_t *, const pthread_mutexattr_t *);
int __real_pthread_cond_init(pthread_cond_t *, const pthread_condattr_t *);
int __real_pthread_cond_wait(pthread_cond_t *, pthread_mutex_t *);


int __wrap_pthread_create(pthread_t *out, const pthread_attr_t *attr, void *(*entry)(void *), void *context)
{
    assert(!attr);
    if (fail_start) {
        *out = ULONG_MAX;  // A failed native out slot is not a published thread.
        return EAGAIN;
    }
    int status = __real_pthread_create(out, attr, entry, context);
    if (!status) ++starts;
    return status;
}

int __wrap_pthread_join(pthread_t thread, void **return_value)
{
    assert(!return_value);
    if (fail_join) return EINVAL;
    int status = __real_pthread_join(thread, return_value);
    if (!status) ++native_joins;
    return status;
}

int __wrap_pthread_mutex_init(pthread_mutex_t *mutex, const pthread_mutexattr_t *attr)
{
    assert(!attr);
    return fail_mutex ? ENOMEM : __real_pthread_mutex_init(mutex, attr);
}

int __wrap_pthread_cond_init(pthread_cond_t *condition, const pthread_condattr_t *attr)
{
    assert(!attr);
    return fail_condition ? ENOMEM : __real_pthread_cond_init(condition, attr);
}

int __wrap_pthread_cond_wait(pthread_cond_t *condition, pthread_mutex_t *mutex)
{
    return fail_park ? EINVAL : __real_pthread_cond_wait(condition, mutex);
}

#ifndef WORKER_HOST_DIRECT_SYSCONF
static bool fail_online;
long __real_sysconf(int);

long __wrap_sysconf(int request)
{
    if (request != _SC_NPROCESSORS_ONLN) return __real_sysconf(request);
    return fail_online ? -1 : __real_sysconf(request);
}
#else
#define __real_sysconf sysconf
#endif

struct monitor {
    pthread_mutex_t mutex;
    pthread_cond_t available;
    pthread_cond_t observations;
    pthread_t caller;
    int waiting, wakes, completed, sum;
    bool start_work;
};

struct work {
    struct monitor *monitor;
    int value;
};

static void *entry(void *context)
{
    struct work *work = context;
    struct monitor *monitor = work->monitor;
    assert(!pthread_equal(monitor->caller, pthread_self()));
    assert(mutex_lock(&monitor->mutex) == 0);
    ++monitor->waiting;
    assert(wake_all(&monitor->observations) == 0);
    while (!monitor->start_work) {
        assert(park(&monitor->available, &monitor->mutex) == 0);
        ++monitor->wakes;
        assert(wake_all(&monitor->observations) == 0);
    }
    monitor->sum += work->value;
    ++monitor->completed;
    assert(mutex_unlock(&monitor->mutex) == 0);
    return NULL;
}

static void trial(bool inject)
{
    enum { workers = 3 };
    struct monitor state = {.caller = pthread_self()};
    struct work work[workers];
    pthread_t threads[workers];
    if (inject) {
        fail_mutex = true;
        assert(mutex_init(&state.mutex) == ENOMEM);
        fail_mutex = false;
        fail_condition = true;
        assert(condition_init(&state.available) == ENOMEM);
        fail_condition = false;
    }
    assert(mutex_init(&state.mutex) == 0);
    assert(condition_init(&state.available) == 0);
    assert(condition_init(&state.observations) == 0);
    assert(mutex_lock(&state.mutex) == 0);
    if (inject) {
        fail_park = true;
        assert(park(&state.available, &state.mutex) == EINVAL);
        fail_park = false;
    }
    for (int i = 0; i < workers; ++i) {
        work[i] = (struct work){&state, i + 1};
        threads[i] = 1234;
        if (inject && i == 1) {
            fail_start = true;
            assert(start(&threads[i], entry, &work[i]) == EAGAIN);
            assert(threads[i] == 1234);
            fail_start = false;
        }
        assert(start(&threads[i], entry, &work[i]) == 0);
    }
    while (state.waiting != workers) assert(park(&state.observations, &state.mutex) == 0);
    assert(wake_one(&state.available) == 0);
    while (!state.wakes) assert(park(&state.observations, &state.mutex) == 0);
    assert(state.completed == 0); // Returning from park does not authorize work.
    state.start_work = true;
    assert(wake_all(&state.available) == 0);
    assert(mutex_unlock(&state.mutex) == 0);
    if (inject) {
        fail_join = true;
        assert(join(threads[0]) == EINVAL);
        fail_join = false;
    }
    for (int i = 0; i < workers; ++i) assert(join(threads[i]) == 0);
    assert(state.completed == workers && state.sum == 6);
    assert(condition_destroy(&state.observations) == 0);
    assert(condition_destroy(&state.available) == 0);
    assert(mutex_destroy(&state.mutex) == 0);
}

int main(void)
{
    assert(probe_thread_size() == sizeof(pthread_t) && probe_thread_alignment() == _Alignof(pthread_t));
    assert(probe_mutex_size() == sizeof(pthread_mutex_t) && probe_mutex_alignment() == _Alignof(pthread_mutex_t));
    assert(probe_condition_size() == sizeof(pthread_cond_t) && probe_condition_alignment() == _Alignof(pthread_cond_t));
    const long online = online_count();
    assert(online == __real_sysconf(_SC_NPROCESSORS_ONLN) && online >= 1);
#ifndef WORKER_HOST_DIRECT_SYSCONF
    fail_online = true;
    assert(online_count() == -1);
    fail_online = false;
#endif
    trial(true);
    for (int i = 0; i < 8; ++i) trial(false);
    assert(starts == 27 && native_joins == starts);
    printf("thread=%zu/%zu mutex=%zu/%zu condition=%zu/%zu online=%ld started=%u joined=%u\n",
           sizeof(pthread_t), _Alignof(pthread_t), sizeof(pthread_mutex_t), _Alignof(pthread_mutex_t),
           sizeof(pthread_cond_t), _Alignof(pthread_cond_t), online, starts, native_joins);
}
