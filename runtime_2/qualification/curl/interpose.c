#include <curl/curl.h>
#include <stdbool.h>
#include <stdlib.h>
#include <unistd.h>

static bool track;
static bool deny_second;
static struct {
    void *owner[8];
    unsigned allocated, released;
} lifecycle;

void *__libc_malloc(size_t size);
void __libc_free(void *memory);

void *malloc(size_t size) {
    // The test pin uses a 24-byte V3 control and a 32-byte lifecycle payload.
    if (!track || size != 56) return __libc_malloc(size);
    if (deny_second && lifecycle.allocated == 1) {
        deny_second = false;
        if (write(2, "denied\n", 7) != 7) _exit(80);
        return NULL;
    }
    if (lifecycle.allocated == 8) _exit(80);
    void *owner = __libc_malloc(size);
    lifecycle.owner[lifecycle.allocated++] = owner;
    return owner;
}

void free(void *memory) {
    if (track && memory) {
        for (unsigned i = 0; i < lifecycle.allocated; ++i) {
            if (lifecycle.owner[i] == memory) {
                lifecycle.owner[i] = NULL;
                ++lifecycle.released;
                break;
            }
        }
    }
    __libc_free(memory);
}

CURLcode curl_global_init(long flags) {
    if (flags != CURL_GLOBAL_DEFAULT) _exit(81);
    if (write(2, "global\n", 7) != 7) _exit(82);
    track = getenv("SCOPED_CURL_TRACK") != NULL;
    deny_second = getenv("SCOPED_CURL_ALLOC_FAIL") != NULL;
    return getenv("SCOPED_CURL_FAIL") ? CURLE_FAILED_INIT : CURLE_OK;
}

CURL *curl_easy_init(void) { _exit(83); }
void curl_easy_cleanup(CURL *handle) { (void)handle; _exit(84); }
void curl_global_cleanup(void) { _exit(85); }

__attribute__((destructor)) static void verify_lifecycle(void) {
    if (!track) return;
    char count[] = "owners 0/0\n";
    count[7] += lifecycle.allocated;
    count[9] += lifecycle.released;
    if (write(2, count, sizeof(count) - 1) != sizeof(count) - 1) _exit(86);
    if (lifecycle.allocated != lifecycle.released) _exit(87);
}
