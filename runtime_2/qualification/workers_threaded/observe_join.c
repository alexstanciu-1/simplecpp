/* Private observer for the qualified generated batch and its copied host bridge. */
#include <assert.h>
#include <inttypes.h>
#include <pthread.h>
#include <stdbool.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>

enum { jobs = 3 };
static pthread_mutex_t lock = PTHREAD_MUTEX_INITIALIZER;
static pthread_cond_t ready = PTHREAD_COND_INITIALIZER;
static uintptr_t owners[jobs];
static unsigned frees[jobs];
static bool recorded[jobs];
static bool published[jobs];
static unsigned sequence;
static bool selected;
static bool grow;
static bool fail_next;
static unsigned injected;

static void acquire(void) { assert(pthread_mutex_lock(&lock) == 0); }
static void release(void) { assert(pthread_mutex_unlock(&lock) == 0); }

void proof_completed(uint64_t index, uint64_t tagged) {
    assert(index < jobs);
    acquire();
    assert(!recorded[index]);
    assert(tagged == 0 || (tagged & 3) == 1);
    owners[index] = tagged & ~(uintptr_t)3;
    recorded[index] = true;
    if (index + 1 < jobs) {
        while (!published[index + 1]) assert(pthread_cond_wait(&ready, &lock) == 0);
    }
    if (!index) {
        assert(sequence == 2);
        published[index] = true;
        ++sequence;
        fprintf(stderr, "complete:0\n");
    }
    release();
}

void proof_published(uint64_t command, uint64_t index) {
    if (command) return;
    acquire();
    assert(index > 0 && index < jobs);
    assert(recorded[index] && !published[index] && index == jobs - 1 - sequence);
    published[index] = true;
    ++sequence;
    fprintf(stderr, "complete:%" PRIu64 "\n", index);
    assert(pthread_cond_broadcast(&ready) == 0);
    release();
}

void proof_selected(uint64_t state) {
    acquire();
    assert(!selected && sequence == jobs);
    selected = true;
    if (state) {
        assert((state & 3) == 1 && (state & ~(uintptr_t)3) == owners[0]);
        assert(owners[0] && owners[1] && owners[2]);
        assert(owners[0] != owners[1] && owners[0] != owners[2] && owners[1] != owners[2]);
        assert(frees[0] == 0 && frees[1] == 1 && frees[2] == 1);
        fprintf(stderr, "select:0\n");
    } else {
        for (size_t i = 0; i < jobs; ++i) assert(!owners[i] && !frees[i]);
        fprintf(stderr, "select:none\n");
    }
    release();
}

void proof_grow(void) {
    acquire();
    assert(selected && sequence == jobs);
    assert(!grow && !owners[0]);
    grow = true;
    fail_next = getenv("PROOF_FAIL_GROW") != NULL;
    fprintf(stderr, "grow:after-all-completions\n");
    release();
}

void *__real_malloc(size_t size);
void *__wrap_malloc(size_t size) {
    acquire();
    const bool fail = fail_next;
    if (fail) {
        fail_next = false;
        ++injected;
        fprintf(stderr, "inject:allocation:%zu\n", size);
    }
    release();
    return fail ? NULL : __real_malloc(size);
}

void __real_free(void *block);
void __wrap_free(void *block) {
    acquire();
    for (size_t i = 0; block && i < jobs; ++i) {
        if (owners[i] == (uintptr_t)block) {
            assert(frees[i]++ == 0);
            fprintf(stderr, "release:%zu\n", i);
        }
    }
    release();
    __real_free(block);
}

int __real_main(int, char **);
int __wrap_main(int argc, char **argv) {
    const int status = __real_main(argc, argv);
    acquire();
    assert(!fail_next && selected);
    if (argc == 1) {
        assert(status == 1 && !grow && !injected);
        for (size_t i = 0; i < jobs; ++i) assert(frees[i] == 1);
    } else {
        assert(grow && injected == (getenv("PROOF_FAIL_GROW") != NULL));
        assert(status == (injected != 0));
    }
    release();
    return status;
}
