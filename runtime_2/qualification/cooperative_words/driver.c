#define _GNU_SOURCE
#include <assert.h>
#include <errno.h>
#include <stddef.h>
#include <stdbool.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <time.h>
#include <unistd.h>

struct promise { void *parent; uint64_t word, status, done; };
struct tagged { uint64_t word, status; };
_Static_assert(sizeof(struct promise) == 32 && _Alignof(struct promise) == 8, "private promise layout");
_Static_assert(offsetof(struct promise, parent) == 0 && offsetof(struct promise, word) == 8
    && offsetof(struct promise, status) == 16 && offsetof(struct promise, done) == 24, "private promise fields");
_Static_assert(sizeof(struct tagged) == 16 && offsetof(struct tagged, status) == 8, "tagged word result");

struct driver { void *next; int64_t delay; };
struct allocation { void *address; int live; };

extern struct promise *scpp_r2_word_promise(void *frame);
extern void scpp_r2_word_resume(void *frame);
extern void scpp_r2_word_destroy(void *frame);

static _Thread_local struct driver *active;
static pid_t thread;
static struct allocation allocations[8];
static void trace(const char *event);
static unsigned acquisitions, retired, reads, attempts;
static void *error_owner;
static unsigned error_reads, error_releases;
extern void __real_free(void *memory);

void __wrap_free(void *memory)
{
    if (error_owner && memory == error_owner) {
        assert(error_reads == 2 && error_releases == 0);
        ++error_releases;
        trace("retire tagged owner");
    }
    __real_free(memory);
}

static void trace(const char *event)
{
    if (!thread) thread = gettid();
    assert(thread == gettid());
    fprintf(stderr, "%s tid=%ld\n", event, (long)thread);
}

void *scpp_r2_word_alloc(uint64_t bytes)
{
    trace("allocate");
    ++attempts;
    const char *fault = getenv("SCPP_WORD_FRAME_FAIL_AT");
    if (fault && strtoul(fault, NULL, 10) == attempts) return NULL;
    assert(acquisitions < sizeof allocations / sizeof allocations[0]);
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

bool scpp_r2_word_timer_ready(int64_t delay)
{
    return delay <= 0;
}

void scpp_r2_word_timer(void *frame, int64_t delay)
{
    trace("timer armed");
    assert(active && !active->next && !active->delay && delay > 0);
    active->next = frame;
    active->delay = delay;
}

void scpp_r2_word_child(void *child, void *parent)
{
    trace("child scheduled");
    assert(active && !active->next && !scpp_r2_word_promise(child)->parent);
    scpp_r2_word_promise(child)->parent = parent;
    active->next = child;
}

void scpp_r2_word_complete(struct promise *promise, uint64_t word, uint64_t status)
{
    trace("complete");
    assert(active && !promise->done);
    promise->word = word;
    promise->status = status;
    promise->done = 1;
    if (promise->parent) {
        assert(!active->next);
        trace("parent scheduled");
        active->next = promise->parent;
    }
}

struct tagged scpp_r2_word_read(void *frame)
{
    trace("read");
    struct promise *p = scpp_r2_word_promise(frame);
    assert(p->done == 1);
    struct tagged result = {p->word, p->status};
    if (p->status) {
        assert((p->status & 3) == 1 || (p->status & 3) == 3);
        trace("read tagged failure");
        if ((p->status & 3) == 1) {
            void *owner = (void *)(uintptr_t)(p->status & ~(uint64_t)3);
            if (!error_owner) error_owner = owner;
            assert(error_owner == owner && !error_releases);
            ++error_reads;
            trace("observe tagged owner");
        }
    }
    p->status = 0;
    p->done = 2;
    ++reads;
    scpp_r2_word_destroy(frame);
    return result;
}

// This success-only qualification driver asserts every host wait completes.
int64_t scpp_r2_word_wait_error(int64_t native)
{
    (void)native;
    abort();
}

struct tagged scpp_r2_word_wait(void *root)
{
    trace("drive enter");
    struct driver *previous = active;
    struct driver loop = {.next = root};
    active = &loop;
    while (!scpp_r2_word_promise(root)->done) {
        void *frame = loop.next;
        assert(frame);
        loop.next = NULL;
        while (loop.delay > 0) {
            trace("driver timer wait");
            int64_t chunk = loop.delay > 86400000 ? 86400000 : loop.delay;
            struct timespec time = {chunk / 1000, (chunk % 1000) * 1000000};
            int status;
            do status = nanosleep(&time, &time); while (status < 0 && errno == EINTR);
            assert(status == 0);
            loop.delay -= chunk;
        }
        trace("resume enter");
        scpp_r2_word_resume(frame);
        trace("resume leave");
    }
    assert(!loop.next && !loop.delay);
    active = previous;
    trace("drive leave");
    return scpp_r2_word_read(root);
}

__attribute__((destructor))
static void prove_balance(void)
{
    assert(acquisitions == retired && acquisitions == reads);
    if (error_owner) assert(error_reads == 2 && error_releases == 1);
    fprintf(stderr, "attempts=%u acquired=%u read=%u retired=%u error_reads=%u error_releases=%u\n",
            attempts, acquisitions, reads, retired, error_reads, error_releases);
}
