#define _GNU_SOURCE
#include <dlfcn.h>
#include <mariadb/mysql.h>
#include <stdio.h>
#include <stdlib.h>

void *__libc_malloc(size_t size);
void __libc_free(void *memory);

static unsigned fail_at, attempt, denied, released, buffered, read_rows;
static void *live[16];
static MYSQL_RES *metadata;
static unsigned metadata_opened, metadata_closed;


__attribute__((constructor)) static void activate(void) {
    const char *selected = getenv("SCPP_MYSQLI_STREAM_ALLOC_AT");
    if (selected) fail_at = (unsigned)strtoul(selected, NULL, 10);
    if (fail_at > sizeof(live) / sizeof(*live)) _Exit(80);
}

int mysql_stmt_fetch(MYSQL_STMT *stmt) {
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_fetch");
    const int status = next(stmt);
    if (status == 0 || status == MYSQL_DATA_TRUNCATED) ++read_rows;
    return status;
}

int mysql_stmt_store_result(MYSQL_STMT *stmt) {
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_store_result");
    ++buffered;
    return next(stmt);
}

MYSQL_RES *mysql_stmt_result_metadata(MYSQL_STMT *stmt) {
    MYSQL_RES *(*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_result_metadata");
    MYSQL_RES *result = next(stmt);
    if (result) {
        if (metadata) _Exit(81);
        metadata = result;
        ++metadata_opened;
    }
    return result;
}

void mysql_free_result(MYSQL_RES *result) {
    void (*next)(MYSQL_RES *) = dlsym(RTLD_NEXT, "mysql_free_result");
    if (result && result == metadata) {
        metadata = NULL;
        ++metadata_closed;
    }
    next(result);
}

void *malloc(size_t size) {
    if (!fail_at || !read_rows || denied) return __libc_malloc(size);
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
    fprintf(stderr, "stream buffered %u rows %u allocation %u denied %u released %u metadata %u/%u\n",
            buffered, read_rows, attempt, denied, released, metadata_closed, metadata_opened);
}
