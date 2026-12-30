#define WIN32_LEAN_AND_MEAN
#include <windows.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <errno.h>

typedef struct { SRWLOCK lock; uint64_t padding[4]; } worker_mutex;
typedef struct { CONDITION_VARIABLE changed; uint64_t padding[5]; } worker_condition;
int64_t scpp_windows_online_count(int);
int scpp_windows_worker_thread_start(uintptr_t *, void *, void *(*)(void *), void *);
int scpp_windows_worker_thread_join(uintptr_t, void **);
int scpp_windows_worker_mutex_init(worker_mutex *, void *);
int scpp_windows_worker_mutex_destroy(worker_mutex *);
int scpp_windows_worker_mutex_lock(worker_mutex *);
int scpp_windows_worker_mutex_unlock(worker_mutex *);
int scpp_windows_worker_condition_init(worker_condition *, void *);
int scpp_windows_worker_condition_destroy(worker_condition *);
int scpp_windows_worker_condition_park(worker_condition *, worker_mutex *);
int scpp_windows_worker_condition_wake_one(worker_condition *);
int scpp_windows_worker_condition_wake_all(worker_condition *);

#define CHECK(test) do { if (!(test)) { fprintf(stderr, "line %d: %s\n", __LINE__, #test); exit(1); } } while (0)

typedef struct {
    worker_mutex lock;
    worker_condition jobs, observed;
    DWORD caller;
    int waiting, permits, completed;
} monitor;

static void *entry(void *arg)
{
    monitor *m = arg;
    CHECK(GetCurrentThreadId() != m->caller);
    CHECK(!scpp_windows_worker_mutex_lock(&m->lock));
    ++m->waiting;
    CHECK(!scpp_windows_worker_condition_wake_one(&m->observed));
    while (!m->permits) CHECK(!scpp_windows_worker_condition_park(&m->jobs, &m->lock));
    --m->permits;
    ++m->completed;
    CHECK(!scpp_windows_worker_condition_wake_one(&m->observed));
    CHECK(!scpp_windows_worker_mutex_unlock(&m->lock));
    return NULL;
}

static void trial(void)
{
    monitor m = {.caller = GetCurrentThreadId()};
    uintptr_t threads[3];
    CHECK(!scpp_windows_worker_mutex_init(&m.lock, NULL));
    CHECK(!scpp_windows_worker_condition_init(&m.jobs, NULL));
    CHECK(!scpp_windows_worker_condition_init(&m.observed, NULL));
    for (int i = 0; i < 3; ++i) CHECK(!scpp_windows_worker_thread_start(&threads[i], NULL, entry, &m));
    CHECK(!scpp_windows_worker_mutex_lock(&m.lock));
    while (m.waiting != 3) CHECK(!scpp_windows_worker_condition_park(&m.observed, &m.lock));
    m.permits = 1;
    CHECK(!scpp_windows_worker_condition_wake_one(&m.jobs));
    while (!m.completed) CHECK(!scpp_windows_worker_condition_park(&m.observed, &m.lock));
    CHECK(m.completed == 1 && !m.permits);
    m.permits = 2;
    CHECK(!scpp_windows_worker_condition_wake_all(&m.jobs));
    CHECK(!scpp_windows_worker_mutex_unlock(&m.lock));
    void *result = NULL;
    CHECK(scpp_windows_worker_thread_join(threads[0], &result) == EINVAL);
    for (int i = 0; i < 3; ++i) CHECK(!scpp_windows_worker_thread_join(threads[i], NULL));
    CHECK(m.completed == 3 && !m.permits);
    CHECK(!scpp_windows_worker_condition_destroy(&m.observed));
    CHECK(!scpp_windows_worker_condition_destroy(&m.jobs));
    CHECK(!scpp_windows_worker_mutex_destroy(&m.lock));
}

int main(void)
{
    CHECK(scpp_windows_online_count(0) == GetActiveProcessorCount(ALL_PROCESSOR_GROUPS));
    CHECK(scpp_windows_online_count(1) == -1);
    uintptr_t thread = 73;
    CHECK(scpp_windows_worker_thread_start(&thread, NULL, NULL, NULL) == EINVAL && thread == 73);
    CHECK(scpp_windows_worker_thread_start(&thread, &thread, entry, NULL) == EINVAL && thread == 73);
    CHECK(scpp_windows_worker_thread_join(0, NULL) == EINVAL);
    trial();
    DWORD initial, final;
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &initial));
    for (int i = 0; i < 4; ++i) trial();
    CHECK(GetProcessHandleCount(GetCurrentProcess(), &final) && initial == final);
    puts("PASS worker count, startup validation, park, wake one/all, join retry and handle cleanup");
    return 0;
}
