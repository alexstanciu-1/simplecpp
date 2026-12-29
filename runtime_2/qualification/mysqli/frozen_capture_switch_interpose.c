#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <mariadb/mysql.h>

extern void *__libc_malloc(size_t);
extern void *__libc_calloc(size_t, size_t);
extern void __libc_free(void *);

enum { WIDTH = 4, EXECUTIONS = 4, RETAINED_BYTES = 267 };
enum capture_phase { idle, captured, bound, executed };

static MYSQL_STMT *statement;
static void *descriptor;
static MYSQL_BIND *capture;
static enum capture_phase phase;
static unsigned prepares, binds, executes, results, closes, connections_closed;
static unsigned captures, capture_drops, descriptors, descriptor_drops, rebinds, denials;
static unsigned staged_at;
static int enabled, inject;
static char retained_text[RETAINED_BYTES];

static void require(int condition, const char *reason) {
    if (condition) return;
    fprintf(stderr, "capture observer: %s\n", reason);
    _Exit(74);
}

__attribute__((constructor)) static void activate(void) {
    const char *mode = getenv("SCPP_MYSQLI_SWITCH_OBSERVER");
    enabled = mode != NULL;
    inject = enabled && !strcmp(mode, "allocate");
    memcpy(retained_text, "retained\0", 9);
    memset(retained_text + 9, 'x', 257);
    retained_text[RETAINED_BYTES - 1] = (char)255;
}

static void check_bytes(const MYSQL_BIND *bind, enum enum_field_types type, const char *bytes, unsigned long length) {
    require(bind->buffer_type == type && bind->buffer_length == length, "unexpected text tag or byte count");
    if (type == MYSQL_TYPE_NULL) {
        require(bind->buffer == NULL, "SQL NULL has an unexpected buffer");
    } else {
        require(bind->buffer != NULL && !memcmp(bind->buffer, bytes, length), "stale or missing counted bytes");
    }
}

static void check_values(void) {
    static const int64_t numbers[] = {11, -42, 23, 97};
    static const double reals[] = {1.25, -2.5, 3.125, -8.5};
    require(executes < EXECUTIONS, "unexpected parameter execution");
    require(capture[0].buffer_type == MYSQL_TYPE_LONGLONG && capture[0].buffer_length == 0
        && capture[0].buffer && !memcmp(capture[0].buffer, &numbers[executes], sizeof(numbers[0])), "stale signed value");
    require(capture[1].buffer_type == MYSQL_TYPE_DOUBLE && capture[1].buffer_length == 0
        && capture[1].buffer && !memcmp(capture[1].buffer, &reals[executes], sizeof(reals[0])), "stale float value");
    switch (executes) {
    case 0:
        check_bytes(&capture[2], MYSQL_TYPE_STRING, "", 0);
        check_bytes(&capture[3], MYSQL_TYPE_NULL, NULL, 0);
        break;
    case 1:
        check_bytes(&capture[2], MYSQL_TYPE_STRING, retained_text, RETAINED_BYTES);
        check_bytes(&capture[3], MYSQL_TYPE_BLOB, "", 0);
        break;
    case 2:
        check_bytes(&capture[2], MYSQL_TYPE_STRING, "", 0);
        check_bytes(&capture[3], MYSQL_TYPE_BLOB, "retry\0z", 7);
        break;
    case 3:
        check_bytes(&capture[2], MYSQL_TYPE_BLOB, "final\0T", 7);
        check_bytes(&capture[3], MYSQL_TYPE_STRING, "end\0B", 5);
        break;
    }
}

MYSQL_STMT *mysql_stmt_init(MYSQL *connection) {
    MYSQL_STMT *(*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_stmt_init");
    MYSQL_STMT *stmt = next(connection);
    if (enabled) {
        require(stmt && !statement, "started a second native statement");
        statement = stmt;
    }
    return stmt;
}

int mysql_stmt_prepare(MYSQL_STMT *stmt, const char *query, unsigned long count) {
    int (*next)(MYSQL_STMT *, const char *, unsigned long) = dlsym(RTLD_NEXT, "mysql_stmt_prepare");
    if (enabled) require(stmt == statement && ++prepares == 1, "prepared a different native statement");
    return next(stmt, query, count);
}

unsigned long mysql_stmt_param_count(MYSQL_STMT *stmt) {
    unsigned long (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_param_count");
    const unsigned long count = next(stmt);
    if (enabled) {
        require(stmt == statement && count == WIDTH, "inspected a different parameter set");
        if (phase == idle && (executes == 1 || executes == 2)) {
            if (executes == 2) require(++rebinds == 1 && descriptor, "lost the original descriptor before rebinding");
            staged_at = executes;
        }
    }
    return count;
}

void *malloc(size_t size) {
    if (enabled && staged_at && size == 24 + 16 * WIDTH) {
        const unsigned ordinal = staged_at;
        staged_at = 0;
        if (ordinal == 2 && inject) {
            ++denials;
            return NULL;
        }
        require(ordinal == 1 && !descriptor && !descriptor_drops, "unexpected retained descriptor allocation");
        descriptor = __libc_malloc(size);
        require(descriptor != NULL, "cannot allocate retained descriptor");
        ++descriptors;
        return descriptor;
    }
    return __libc_malloc(size);
}

void *calloc(size_t count, size_t size) {
    void *result = __libc_calloc(count, size);
    if (enabled && count == WIDTH && size == sizeof(MYSQL_BIND) + sizeof(uint64_t)) {
        require(phase == idle && !capture && captures == capture_drops && captures == executes,
                "new capture overlaps the previous execution");
        staged_at = 0;
        require(result != NULL, "cannot allocate execution capture");
        capture = result;
        phase = captured;
        ++captures;
    }
    return result;
}

my_bool mysql_stmt_bind_param(MYSQL_STMT *stmt, MYSQL_BIND *bind) {
    my_bool (*next)(MYSQL_STMT *, MYSQL_BIND *) = dlsym(RTLD_NEXT, "mysql_stmt_bind_param");
    if (enabled) {
        require(stmt == statement && phase == captured && bind == capture && binds == executes,
                "Connector/C did not receive the current capture");
        require(executes == 0 ? !descriptor : descriptor && !descriptor_drops, "wrong retained descriptor lifetime");
        if (executes >= 2) require(rebinds == 1 && denials == (unsigned)inject, "rebind did not take its expected failure path");
        check_values();
        phase = bound;
        ++binds;
    }
    return next(stmt, bind);
}

int mysql_stmt_execute(MYSQL_STMT *stmt) {
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_execute");
    if (enabled) {
        require(stmt == statement && phase == bound && capture && captures == binds && binds == executes + 1,
                "executed without the current live bound capture");
        check_values();
    }
    const int status = next(stmt);
    if (enabled) {
        require(!status, "Connector/C rejected an expected execution");
        phase = executed;
        ++executes;
    }
    return status;
}

void free(void *value) {
    if (enabled && value) {
        if (value == capture) {
            require(phase == executed && executes == capture_drops + 1, "capture released at the wrong phase");
            ++capture_drops;
            phase = idle;
            capture = NULL;
        } else if (value == descriptor) {
            require(closes == 1 && results == EXECUTIONS && !descriptor_drops, "descriptor lost before explicit statement close");
            ++descriptor_drops;
            descriptor = NULL;
        }
    }
    __libc_free(value);
}

my_bool mysql_stmt_bind_result(MYSQL_STMT *stmt, MYSQL_BIND *columns) {
    my_bool (*next)(MYSQL_STMT *, MYSQL_BIND *) = dlsym(RTLD_NEXT, "mysql_stmt_bind_result");
    if (enabled) require(stmt == statement && phase == idle && capture_drops == executes
        && ++results == executes, "retrieved a different or still-captured result");
    return next(stmt, columns);
}

my_bool mysql_stmt_close(MYSQL_STMT *stmt) {
    my_bool (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_close");
    if (enabled) require(stmt == statement && ++closes == 1 && results == EXECUTIONS && descriptor,
        "did not close the same statement exactly once");
    return next(stmt);
}

void mysql_close(MYSQL *connection) {
    void (*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_close");
    if (enabled) require(++connections_closed == 1 && closes == 1 && descriptor_drops == 1,
        "expected the statement and descriptor to retire before the connection");
    next(connection);
}

__attribute__((destructor)) static void finish(void) {
    if (!enabled) return;
    require(prepares == 1 && binds == EXECUTIONS && executes == EXECUTIONS && results == EXECUTIONS
        && captures == EXECUTIONS && capture_drops == EXECUTIONS && phase == idle
        && descriptors == 1 && descriptor_drops == 1 && closes == 1 && connections_closed == 1
        && rebinds == 1 && denials == (unsigned)inject, "incomplete single-statement trace");
    fprintf(stderr, "1 statement, %u live binds, %u executions, %u results, %u/%u captures, %u/%u descriptors, %u close, %u rebind denial\n",
        binds, executes, results, capture_drops, captures, descriptor_drops, descriptors, closes, denials);
}
