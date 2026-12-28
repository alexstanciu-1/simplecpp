#define _GNU_SOURCE
#include <assert.h>
#include <errno.h>
#include <inttypes.h>
#include <stddef.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <time.h>
#include <unistd.h>

struct allocation { void *address; int live; };
static struct allocation allocations[32];
static unsigned acquisitions, retired, reads, attempts, sleep_calls;
static pid_t thread;
static void *error_owner;
static unsigned error_reads, error_releases;

extern void __real_free(void *memory);
extern int __real_clock_nanosleep(clockid_t clock, int flags, const struct timespec *request, struct timespec *remaining);

static void trace(const char *event)
{
    if (!thread) thread = gettid();
    assert(thread == gettid());
    fprintf(stderr, "%s tid=%ld\n", event, (long)thread);
}

void probe_event(int event)
{
    static const char *const events[] = {
        "", "timer armed", "child scheduled", "complete", "parent scheduled",
        "drive enter", "drive leave", "resume enter", "resume leave",
    };
    assert(event > 0 && (size_t)event < sizeof events / sizeof *events);
    trace(events[event]);
}

void probe_invalid(uint64_t state)
{
    fprintf(stderr, "private scheduler blocked state=%" PRIu64 "\n", state);
    abort();
}

void *scpp_r2_word_alloc(uint64_t bytes)
{
    trace("allocate");
    ++attempts;
    const char *fault = getenv("SCPP_WORD_FRAME_FAIL_AT");
    if (fault && strtoul(fault, NULL, 10) == attempts) return NULL;
    assert(acquisitions < sizeof allocations / sizeof *allocations);
    void *result = malloc(bytes);
    if (result) allocations[acquisitions++] = (struct allocation){result, 1};
    return result;
}

void scpp_r2_word_free(void *memory)
{
    if (!memory) return;
    trace("retire");
    for (unsigned i = 0; i < acquisitions; ++i) {
        if (allocations[i].address != memory || !allocations[i].live) continue;
        allocations[i].live = 0;
        ++retired;
        free(memory);
        return;
    }
    assert(!"double or untracked frame retirement");
}

void probe_read(uint64_t state)
{
    trace("read");
    if (state) {
        assert((state & 3) == 1 || (state & 3) == 3);
        trace("read tagged failure");
        if ((state & 3) == 1) {
            void *owner = (void *)(uintptr_t)(state & ~(uint64_t)3);
            if (!error_owner) error_owner = owner;
            assert(error_owner == owner && !error_releases);
            ++error_reads;
            trace("observe tagged owner");
        }
    }
    ++reads;
}

void __wrap_free(void *memory)
{
    if (error_owner && memory == error_owner) {
        assert(error_reads == 2 && error_releases == 0);
        ++error_releases;
        trace("retire tagged owner");
    }
    __real_free(memory);
}

int __wrap_clock_nanosleep(clockid_t clock, int flags, const struct timespec *request, struct timespec *remaining)
{
    trace("driver timer wait");
    assert(clock == CLOCK_MONOTONIC && flags == 0);
    ++sleep_calls;
    const char *test = getenv("SCPP_SCHEDULER_HOST_TEST");
    if (!test) return __real_clock_nanosleep(clock, flags, request, remaining);
    fprintf(stderr, "request=%ld.%09ld\n", (long)request->tv_sec, request->tv_nsec);
    if (*test == 'i' && sleep_calls == 1) {
        *remaining = (struct timespec){0, 1000000};
        return EINTR;
    }
    return 0;
}

__attribute__((destructor))
static void prove_balance(void)
{
    assert(acquisitions == retired && acquisitions == reads);
    if (error_owner) assert(error_reads == 2 && error_releases == 1);
    fprintf(stderr, "attempts=%u acquired=%u read=%u retired=%u error_reads=%u error_releases=%u\n",
            attempts, acquisitions, reads, retired, error_reads, error_releases);
}
