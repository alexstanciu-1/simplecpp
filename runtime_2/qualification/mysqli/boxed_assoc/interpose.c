#define _GNU_SOURCE
#include <dlfcn.h>
#include <mariadb/mysql.h>
#include <stdio.h>
#include <stdlib.h>
#include <unistd.h>

void *__libc_malloc(size_t size);
void __libc_free(void *memory);

static unsigned fail_at, attempt, denied, released;
static void *live[8];

void mysql_close(MYSQL *db) {
    void (*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_close");
    next(db);
    const char *selected = getenv("SCPP_MYSQLI_ASSOC_ALLOC_AT");
    if (selected) fail_at = (unsigned)strtoul(selected, NULL, 10);
    if (fail_at > sizeof(live) / sizeof(*live)) _exit(80);
}

void *malloc(size_t size) {
    if (!fail_at || denied) return __libc_malloc(size);
    if (++attempt == fail_at) {
        ++denied;
        return NULL;
    }
    void *value = __libc_malloc(size);
    live[attempt - 1] = value;
    return value;
}

void free(void *memory) {
    if (memory) {
        for (unsigned i = 0; i < sizeof(live) / sizeof(*live); ++i) {
            if (live[i] == memory) {
                live[i] = NULL;
                ++released;
                break;
            }
        }
    }
    __libc_free(memory);
}

__attribute__((destructor)) static void report(void) {
    fprintf(stderr, "assoc allocation %u denied %u released %u\n", attempt, denied, released);
}
