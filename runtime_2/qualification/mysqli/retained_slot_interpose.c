#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <mariadb/mysql.h>

extern void *__libc_malloc(size_t);
extern void *__libc_calloc(size_t, size_t);
extern void __libc_free(void *);
static const char *fault;
static unsigned width = 3;
static unsigned inspections, attempts, denial, executions;
static void *slots[8], *captures[8];
static unsigned slot_allocated, slot_freed, capture_allocated, capture_freed;
static int arm_stage, arm_capture;

__attribute__((constructor)) static void activate(void) {
    fault = getenv("SCPP_MYSQLI_RETAINED_FAULT");
    if (fault && !strcmp(fault, "observe")) width = 4;
}

unsigned long mysql_stmt_param_count(MYSQL_STMT *stmt) {
    unsigned long (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_param_count");
    const unsigned long count = next(stmt);
    if (fault && count == width) {
        ++inspections;
        arm_stage = 1;
    }
    return count;
}

int mysql_stmt_execute(MYSQL_STMT *stmt) {
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_execute");
    const int result = next(stmt);
    if (fault && result == 0 && ++executions == 1) arm_capture = 1;
    return result;
}

void mysql_close(MYSQL *db) {
    void (*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_close");
    if (fault) fprintf(stderr, "%u retained pack released before connection close\n", slot_freed);
    next(db);
}

void *malloc(size_t size) {
    if (arm_stage && size == 24 + 16 * width) {
        arm_stage = 0;
        if (++attempts == 2 && !strcmp(fault, "stage")) {
            ++denial;
            return NULL;
        }
        void *value = __libc_malloc(size);
        if (slot_allocated >= sizeof(slots) / sizeof(*slots)) _Exit(82);
        slots[slot_allocated++] = value;
        return value;
    }
    return __libc_malloc(size);
}

void *calloc(size_t count, size_t size) {
    if (fault && count == width && size == sizeof(MYSQL_BIND) + sizeof(unsigned long)) {
        if (arm_capture && !strcmp(fault, "capture")) {
            arm_capture = 0;
            ++denial;
            return NULL;
        }
        void *value = __libc_calloc(count, size);
        if (capture_allocated >= sizeof(captures) / sizeof(*captures)) _Exit(83);
        captures[capture_allocated++] = value;
        return value;
    }
    return __libc_calloc(count, size);
}

void free(void *value) {
    if (fault && value) {
        for (unsigned i = 0; i < slot_allocated; ++i) {
            if (slots[i] == value) {
                slots[i] = NULL;
                ++slot_freed;
            }
        }
        for (unsigned i = 0; i < capture_allocated; ++i) {
            if (captures[i] == value) {
                captures[i] = NULL;
                ++capture_freed;
            }
        }
    }
    __libc_free(value);
}

__attribute__((destructor)) static void finish(void) {
    if (fault) {
        fprintf(stderr, "%u/%u retained slots %u/%u captures %u execute %u count %u denial\n",
            slot_freed, slot_allocated, capture_freed, capture_allocated, executions, inspections, denial);
    }
}
