#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <mariadb/mysql.h>

extern void *__libc_malloc(size_t);
extern void *__libc_realloc(void *, size_t);
static const char *fault;
static MYSQL_STMT *active, *failed_stmt;
static unsigned error, enables, resets, nonzero, binds, executes, injected, denied;
static int arm;
static char long_message[4097];

__attribute__((constructor)) static void activate(void) {
    fault = getenv("SCPP_MYSQLI_BATCH_BULK");
    memset(long_message, 'x', sizeof(long_message) - 1);
}

static int is_fault(const char *name) { return fault && !strcmp(fault, name); }

static void fail(MYSQL_STMT *stmt, unsigned int code) {
    failed_stmt = stmt;
    error = code;
}

my_bool mysql_stmt_attr_set(MYSQL_STMT *stmt, enum enum_stmt_attr_type attr, const void *value) {
    my_bool (*next)(MYSQL_STMT *, enum enum_stmt_attr_type, const void *) = dlsym(RTLD_NEXT, "mysql_stmt_attr_set");
    if (attr != STMT_ATTR_ARRAY_SIZE) return next(stmt, attr, value);
    const unsigned int size = *(const unsigned int *)value;
    if (size) {
        if (active) _Exit(87);
        ++enables;
        if (is_fault("enable") && !injected) {
            ++injected;
            fail(stmt, 4904);
            return 1;
        }
        error = 0;
        const my_bool status = next(stmt, attr, value);
        if (!status) active = stmt;
        return status;
    }

    ++resets;
    const my_bool status = next(stmt, attr, value);
    unsigned int observed = 0;
    if (mysql_stmt_attr_get(stmt, STMT_ATTR_ARRAY_SIZE, &observed) || observed != 0) ++nonzero;
    active = NULL;
    if (is_fault("bind-reset") && error == 4901) {
        fail(stmt, 4903);
        return 1;
    }
    error = 0;
    return status;
}

my_bool mysql_stmt_bind_param(MYSQL_STMT *stmt, MYSQL_BIND *bindings) {
    my_bool (*next)(MYSQL_STMT *, MYSQL_BIND *) = dlsym(RTLD_NEXT, "mysql_stmt_bind_param");
    ++binds;
    if (stmt == active && !injected && (is_fault("bind") || is_fault("bind-reset") || is_fault("diagnostic"))) {
        ++injected;
        fail(stmt, 4901);
        return 1;
    }
    return next(stmt, bindings);
}

int mysql_stmt_execute(MYSQL_STMT *stmt) {
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_execute");
    ++executes;
    if (stmt == active && !injected && is_fault("execute")) {
        ++injected;
        fail(stmt, 4902);
        return 1;
    }
    return next(stmt);
}

unsigned int mysql_stmt_errno(MYSQL_STMT *stmt) {
    unsigned int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_errno");
    return stmt == failed_stmt && error ? error : next(stmt);
}

const char *mysql_stmt_error(MYSQL_STMT *stmt) {
    const char *(*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_error");
    if (stmt != failed_stmt || !error) return next(stmt);
    switch (error) {
    case 4901:
        if (is_fault("diagnostic")) {
            arm = 1;
            return long_message;
        }
        return "forced array bind failure";
    case 4902: return "forced array execute failure";
    case 4903: return "forced array reset reporting failure";
    default: return "forced array enable failure";
    }
}

static int denies(size_t size) {
    if (!arm || size < sizeof(long_message) || denied) return 0;
    arm = 0;
    ++denied;
    return 1;
}

void *malloc(size_t size) { return denies(size) ? NULL : __libc_malloc(size); }
void *realloc(void *ptr, size_t size) { return denies(size) ? NULL : __libc_realloc(ptr, size); }

__attribute__((destructor)) static void finish(void) {
    if (fault) fprintf(stderr, "%u enables %u resets %u nonzero resets %u binds %u executes %u host denials %u allocation denial\n",
                       enables, resets, nonzero, binds, executes, injected, denied);
}
