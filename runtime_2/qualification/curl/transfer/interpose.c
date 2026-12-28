#define _GNU_SOURCE
#include <curl/curl.h>
#include <dlfcn.h>
#include <stdbool.h>
#include <stdlib.h>
#include <unistd.h>

void *__libc_calloc(size_t count, size_t size);
void *__libc_malloc(size_t size);
void __libc_free(void *memory);

static unsigned opened, closed, captured, dropped;
static bool track, fail_text, fail_init, reject_text;
static void *live_capture;

__attribute__((constructor)) static void select_fault(void) {
    const char *counter = getenv("SCOPED_CURL_CAPTURE_COUNTER");
    track = counter && *counter;
    fail_init = getenv("SCOPED_CURL_EASY_FAIL") != NULL;
    fail_text = getenv("SCOPED_CURL_OUTPUT_FAIL") != NULL;
}

void *calloc(size_t count, size_t size) {
    void *result = __libc_calloc(count, size);
    // The pinned capture layout is private. No matching native allocation is
    // observed in libcurl while a capture is live on the qualified host.
    if (track && !live_capture && count == 1 && size == 408 && result) {
        live_capture = result;
        ++captured;
    }
    return result;
}

void *malloc(size_t size) {
    if (reject_text) {
        reject_text = false;
        if (write(2, "output-denied\n", 14) != 14) _exit(80);
        return NULL;
    }
    return __libc_malloc(size);
}

void free(void *memory) {
    if (memory && memory == live_capture) {
        live_capture = NULL;
        ++dropped;
    }
    __libc_free(memory);
}

CURL *curl_easy_init(void) {
    if (fail_init && opened == 1) return NULL;
    CURL *(*next)(void) = dlsym(RTLD_NEXT, "curl_easy_init");
    CURL *easy = next();
    if (easy) ++opened;
    return easy;
}

void curl_easy_cleanup(CURL *easy) {
    void (*next)(CURL *) = dlsym(RTLD_NEXT, "curl_easy_cleanup");
    next(easy);
    ++closed;
    if (fail_text && closed == 2) reject_text = true;
}

__attribute__((destructor)) static void verify_lifecycle(void) {
    const char report[] = {
        'e', 'a', 's', 'y', ' ', '0' + opened, '/', '0' + closed,
        ' ', 'c', 'a', 'p', 't', 'u', 'r', 'e', ' ', '0' + captured, '/', '0' + dropped, '\n'
    };
    if (write(2, report, sizeof(report)) != sizeof(report)) _exit(81);
    if (opened != closed || captured != dropped || live_capture) _exit(82);
}
