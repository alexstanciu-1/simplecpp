#define _GNU_SOURCE
#include <curl/curl.h>
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

void *__libc_malloc(size_t size);
void __libc_free(void *memory);

static struct curl_slist *live;
static unsigned nodes, appended, freed, denied, opened, closed, closed_before_list;
static unsigned stage_call, stage_denied, stage_released;
static int stage_armed;
static void *stage_prior;

CURL *curl_easy_init(void) {
    CURL *(*next)(void) = dlsym(RTLD_NEXT, "curl_easy_init");
    CURL *easy = next();
    if (easy) ++opened;
    return easy;
}

void curl_easy_cleanup(CURL *easy) {
    void (*next)(CURL *) = dlsym(RTLD_NEXT, "curl_easy_cleanup");
    next(easy);
    ++closed;
}

struct curl_slist *curl_slist_append(struct curl_slist *list, const char *line) {
    struct curl_slist *(*next)(struct curl_slist *, const char *) = dlsym(RTLD_NEXT, "curl_slist_append");
    if (list ? list != live : strncmp(line, "X-Curl-Proof-", 13) != 0) return next(list, line);
    if (list && nodes == 1 && denied == 0 && getenv("SCOPED_CURL_HEADER_FAIL")) {
        ++denied;
        return NULL;
    }
    struct curl_slist *head = next(list, line);
    if (head) {
        if (!list) {
            if (live) _exit(80);
            live = head;
            closed_before_list = closed;
        }
        ++nodes;
        ++appended;
    }
    return head;
}

void curl_slist_free_all(struct curl_slist *list) {
    void (*next)(struct curl_slist *) = dlsym(RTLD_NEXT, "curl_slist_free_all");
    if (list && list == live) {
        if (closed != closed_before_list + 1) _exit(81);
        unsigned count = 0;
        for (const struct curl_slist *node = list; node; node = node->next) ++count;
        if (count != nodes) _exit(82);
        freed += count;
        nodes = 0;
        live = NULL;
    }
    next(list);
}

ssize_t write(int fd, const void *bytes, size_t count) {
    ssize_t (*next)(int, const void *, size_t) = dlsym(RTLD_NEXT, "write");
    if (fd == 1 && count == 10 && memcmp(bytes, "stage-arm\n", count) == 0 && getenv("SCOPED_CURL_HEADER_STAGE_FAIL")) {
        stage_armed = 1;
    }
    return next(fd, bytes, count);
}

void *malloc(size_t size) {
    if (stage_armed) {
        ++stage_call;
        if (stage_call == 2) {
            ++stage_denied;
            stage_armed = 0;
            return NULL;
        }
        stage_prior = __libc_malloc(size);
        return stage_prior;
    }
    return __libc_malloc(size);
}

void free(void *memory) {
    if (memory && memory == stage_prior) {
        ++stage_released;
        stage_prior = NULL;
    }
    __libc_free(memory);
}

__attribute__((destructor)) static void verify_lifecycle(void) {
    if (getenv("SCOPED_CURL_HEADER_STAGE_FAIL")) {
        fprintf(stderr, "stage %u denied %u released %u\n", stage_call, stage_denied, stage_released);
        if (stage_call != 2 || stage_denied != 1 || stage_released != 1 || stage_prior) _exit(84);
    }
    fprintf(stderr, "easy %u/%u headers %u/%u denied %u\n", opened, closed, appended, freed, denied);
    if (opened != closed || appended != freed || live || nodes) _exit(83);
}
