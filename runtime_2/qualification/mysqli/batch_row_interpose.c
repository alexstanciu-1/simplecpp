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
static void *copy;
static unsigned text_allocs, text_frees, denied, binds, executes, array_mode;

__attribute__((constructor)) static void activate(void) {
    fault = getenv("SCPP_MYSQLI_BATCH_ROW");
}

my_bool mysql_stmt_attr_set(MYSQL_STMT *stmt, enum enum_stmt_attr_type attr, const void *value) {
    my_bool (*next)(MYSQL_STMT *, enum enum_stmt_attr_type, const void *) = dlsym(RTLD_NEXT, "mysql_stmt_attr_set");
    if (attr == STMT_ATTR_ARRAY_SIZE) ++array_mode;
    return next(stmt, attr, value);
}

my_bool mysql_stmt_bind_param(MYSQL_STMT *stmt, MYSQL_BIND *bindings) {
    my_bool (*next)(MYSQL_STMT *, MYSQL_BIND *) = dlsym(RTLD_NEXT, "mysql_stmt_bind_param");
    ++binds;
    return next(stmt, bindings);
}

int mysql_stmt_execute(MYSQL_STMT *stmt) {
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_execute");
    ++executes;
    return next(stmt);
}

void *malloc(size_t size) {
    if (fault && !strcmp(fault, "column")) {
        if (size == 173 && !text_allocs) {
            copy = __libc_malloc(size);
            if (copy) ++text_allocs;
            return copy;
        }
        if (size == 199 && copy && !denied) {
            ++denied;
            return NULL;
        }
    }
    return __libc_malloc(size);
}

void *calloc(size_t count, size_t size) {
    if (fault && !strcmp(fault, "row") && executes == 1 && count == 2 && size == sizeof(MYSQL_BIND) && !denied) {
        ++denied;
        return NULL;
    }
    return __libc_calloc(count, size);
}

void free(void *value) {
    if (copy && value == copy) {
        copy = NULL;
        ++text_frees;
    }
    __libc_free(value);
}

__attribute__((destructor)) static void finish(void) {
    if (fault) fprintf(stderr, "%u binds %u executes %u array-mode sets %u/%u text copies %u denial\n",
                       binds, executes, array_mode, text_frees, text_allocs, denied);
}
