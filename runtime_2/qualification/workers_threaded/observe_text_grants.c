/* Count allocation and retirement of the one owning copy in the background job. */
#include <assert.h>
#include <pthread.h>
#include <stdbool.h>
#include <stdatomic.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static pthread_t caller;
static _Thread_local void *copy;
static atomic_uint attempts;
static atomic_uint live;
static atomic_uint freed;
static bool deny_copy;
static bool deny_delivery;
static bool delivery_seen;
static bool fail_next_caller;
static unsigned delivery_denials;
/* Two distinguishable sizes from the fixture's three-element vector and long text. */
enum { text_bytes = 39, vector_bytes = 72, tracked_limit = 8 };
static void *caller_text[tracked_limit];
static unsigned caller_text_allocated;

static void record_caller_text(void *block) {
    for (unsigned i = 0; i < tracked_limit; ++i) {
        if (caller_text[i]) continue;
        caller_text[i] = block;
        ++caller_text_allocated;
        return;
    }
    abort();
}

void proof_text_result_growth(void) {
    assert(pthread_equal(caller, pthread_self()));
    assert(atomic_load(&live) == 0);
    assert(!delivery_seen);
    delivery_seen = true;
    fail_next_caller = deny_delivery;
}

void *__real_malloc(size_t size);
void *__wrap_malloc(size_t size) {
    if (pthread_equal(caller, pthread_self())) {
        if (fail_next_caller) {
            fail_next_caller = false;
            ++delivery_denials;
            return NULL;
        }
        void *block = __real_malloc(size);
        if (block && (size == text_bytes || size == vector_bytes)) record_caller_text(block);
        return block;
    }
    if (size != text_bytes) return __real_malloc(size);
    assert(!copy);
    atomic_fetch_add(&attempts, 1);
    if (deny_copy) return NULL;
    copy = __real_malloc(size);
    assert(copy);
    atomic_fetch_add(&live, 1);
    return copy;
}

void __real_free(void *block);
void __wrap_free(void *block) {
    if (block) {
        if (pthread_equal(caller, pthread_self())) {
            for (unsigned i = 0; i < tracked_limit; ++i) {
                if (caller_text[i] == block) caller_text[i] = NULL;
            }
        } else if (block == copy) {
            copy = NULL;
            atomic_fetch_sub(&live, 1);
            atomic_fetch_add(&freed, 1);
        }
    }
    __real_free(block);
}

int __real_main(int argc, char **argv);
int __wrap_main(int argc, char **argv) {
    caller = pthread_self();
    const char *fault = getenv("SCPP_TEXT_PROOF_FAILURE");
    deny_copy = fault && strcmp(fault, "copy") == 0;
    deny_delivery = fault && strcmp(fault, "delivery") == 0;
    const int status = __real_main(argc, argv);
    assert(!fail_next_caller && atomic_load(&live) == 0 && caller_text_allocated >= 2);
    for (unsigned i = 0; i < tracked_limit; ++i) assert(!caller_text[i]);
    fprintf(stderr, "worker text allocations=%u free=%u delivery=%u denied=%u\n",
            atomic_load(&attempts), atomic_load(&freed), (unsigned)delivery_seen, delivery_denials);
    return status;
}
