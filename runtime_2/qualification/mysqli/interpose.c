#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <locale.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <mariadb/mysql.h>

static int defaults, deny_allocation, armed, failures;
static unsigned connects, closes, stored, freed;
static int statements, deny_registration;
static unsigned statement_opens, statement_closes, successful_prepares;
static struct { MYSQL *db; MYSQL_STMT *stmt; } live[16];

extern void *__libc_malloc(size_t size);
extern void *__libc_calloc(size_t count, size_t size);
extern void *__libc_realloc(void *ptr, size_t size);
static const char *deny_cursor_overflow;
static int cursor_armed;
static MYSQL_STMT *cursor_result;
static unsigned cursor_binds, cursor_drains, cursor_stores;
static int direct_cursor_trace, deny_direct_locale;
static unsigned direct_used, direct_freed, direct_buffered, direct_prepared;
static MYSQL_RES *direct_result;
static const char *prepared_fault;
static MYSQL_RES *prepared_meta;
static MYSQL_STMT *prepared_result;
static unsigned metadata_opened, metadata_closed, results_stored, results_released;


__attribute__((constructor)) static void activate(void) {
    defaults = getenv("SCPP_MYSQLI_DEFAULTS") != NULL;
    deny_allocation = getenv("SCPP_MYSQLI_RESULT_ALLOCATION") != NULL;
    deny_registration = getenv("SCPP_MYSQLI_STATEMENT_ALLOCATION") != NULL;
    statements = deny_registration || getenv("SCPP_MYSQLI_STATEMENTS") != NULL;
    deny_cursor_overflow = getenv("SCPP_MYSQLI_CURSOR_ALLOCATION");
    direct_cursor_trace = getenv("SCPP_MYSQLI_DIRECT_TRACE") != NULL;
    deny_direct_locale = getenv("SCPP_MYSQLI_DIRECT_LOCALE") != NULL;
    prepared_fault = getenv("SCPP_MYSQLI_PREPARED_ALLOCATION");
}

void *malloc(size_t size) {
    if (cursor_armed && !strcmp(deny_cursor_overflow, "native")) {
        cursor_armed = 0;
        ++failures;
        return NULL;
    }
    if (armed) {
        armed = 0;
        ++failures;
        return NULL;
    }
    return __libc_malloc(size);
}

void *calloc(size_t count, size_t size) {
    if (armed) {
        armed = 0;
        ++failures;
        return NULL;
    }
    return __libc_calloc(count, size);
}

void *realloc(void *ptr, size_t size) {
    if (cursor_armed) {
        cursor_armed = 0;
        ++failures;
        return NULL;
    }
    return __libc_realloc(ptr, size);
}

my_bool mysql_stmt_bind_result(MYSQL_STMT *stmt, MYSQL_BIND *bindings) {
    my_bool (*next)(MYSQL_STMT *, MYSQL_BIND *) = dlsym(RTLD_NEXT, "mysql_stmt_bind_result");
    const my_bool status = next(stmt, bindings);
    if (deny_cursor_overflow && !status) {
        cursor_result = stmt;
        ++cursor_binds;
    }
    return status;
}

int mysql_stmt_fetch(MYSQL_STMT *stmt) {
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_fetch");
    const int status = next(stmt);
    if (stmt == cursor_result && status == MYSQL_DATA_TRUNCATED && !failures) cursor_armed = 1;
    return status;
}

MYSQL *mysql_real_connect(MYSQL *db, const char *host, const char *user, const char *password, const char *database,
        unsigned int port, const char *socket, unsigned long flags) {
    if (defaults) {
        ++connects;
        fprintf(stderr, "%s|%s|%s|%s|%u|%s|%lu\n", host, user, password, database ? database : "-", port,
            socket ? socket : "-", flags);
        return NULL;
    }
    MYSQL *(*next)(MYSQL *, const char *, const char *, const char *, const char *, unsigned int,
        const char *, unsigned long) = dlsym(RTLD_NEXT, "mysql_real_connect");
    return next(db, host, user, password, database, port, socket, flags);
}

unsigned int mysql_errno(MYSQL *db) {
    if (defaults) return 2002;
    unsigned int (*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_errno");
    return next(db);
}

const char *mysql_error(MYSQL *db) {
    if (defaults) return "injected connection failure";
    const char *(*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_error");
    return next(db);
}

void mysql_close(MYSQL *db) {
    void (*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_close");
    if (statements) {
        for (size_t i = 0; i < sizeof(live) / sizeof(*live); ++i) {
            if (live[i].db == db && live[i].stmt) _Exit(80);
        }
    }
    ++closes;
    next(db);
}

locale_t newlocale(int mask, const char *name, locale_t base) {
    if (deny_direct_locale && mask == LC_NUMERIC_MASK && !strcmp(name, "C")) {
        deny_direct_locale = 0;
        errno = ENOMEM;
        return NULL;
    }
    locale_t (*next)(int, const char *, locale_t) = dlsym(RTLD_NEXT, "newlocale");
    return next(mask, name, base);
}

MYSQL_RES *mysql_use_result(MYSQL *db) {
    MYSQL_RES *(*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_use_result");
    MYSQL_RES *rows = next(db);
    if (direct_cursor_trace && rows) {
        if (direct_result) _Exit(87);
        direct_result = rows;
        ++direct_used;
    }
    return rows;
}

MYSQL_RES *mysql_store_result(MYSQL *db) {
    if (direct_cursor_trace) ++direct_buffered;
    MYSQL_RES *(*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_store_result");
    MYSQL_RES *rows = next(db);
    if (rows && ++stored == 2 && deny_allocation) armed = 1;
    return rows;
}

void mysql_free_result(MYSQL_RES *rows) {
    if (direct_cursor_trace && rows && rows == direct_result) {
        direct_result = NULL;
        ++direct_freed;
    }
    void (*next)(MYSQL_RES *) = dlsym(RTLD_NEXT, "mysql_free_result");
    if (rows) ++freed;
    if (rows && rows == prepared_meta) {
        prepared_meta = NULL;
        ++metadata_closed;
    }
    next(rows);
}

MYSQL_STMT *mysql_stmt_init(MYSQL *db) {
    MYSQL_STMT *(*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_stmt_init");
    MYSQL_STMT *stmt = next(db);
    if (!statements || !stmt) return stmt;
    for (size_t i = 0; i < sizeof(live) / sizeof(*live); ++i) {
        if (!live[i].stmt) {
            live[i].db = db;
            live[i].stmt = stmt;
            ++statement_opens;
            return stmt;
        }
    }
    _Exit(81);
}

int mysql_stmt_prepare(MYSQL_STMT *stmt, const char *sql, unsigned long length) {
    int (*next)(MYSQL_STMT *, const char *, unsigned long) = dlsym(RTLD_NEXT, "mysql_stmt_prepare");
    const int result = next(stmt, sql, length);
    if (!result && statements && ++successful_prepares == 2 && deny_registration) armed = 1;
    return result;
}

my_bool mysql_stmt_close(MYSQL_STMT *stmt) {
    my_bool (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_close");
    if (statements) {
        size_t i = 0;
        while (i < sizeof(live) / sizeof(*live) && live[i].stmt != stmt) ++i;
        if (i == sizeof(live) / sizeof(*live)) _Exit(82);
        live[i].stmt = NULL;
        ++statement_closes;
    }
    return next(stmt);
}

MYSQL_RES *mysql_stmt_result_metadata(MYSQL_STMT *stmt) {
    MYSQL_RES *(*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_result_metadata");
    MYSQL_RES *rows = next(stmt);
    if (prepared_fault && rows) {
        if (prepared_meta) _Exit(84);
        prepared_meta = rows;
        ++metadata_opened;
    }
    return rows;
}

int mysql_stmt_store_result(MYSQL_STMT *stmt) {
    if (direct_cursor_trace) ++direct_prepared;
    int (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_store_result");
    const int result = next(stmt);
    if (deny_cursor_overflow) ++cursor_stores;
    if (prepared_fault && result == 0) {
        if (prepared_result) _Exit(85);
        prepared_result = stmt;
        if (++results_stored == 2 && !strcmp(prepared_fault, "capture")) armed = 1;
    }
    return result;
}

my_bool mysql_stmt_free_result(MYSQL_STMT *stmt) {
    my_bool (*next)(MYSQL_STMT *) = dlsym(RTLD_NEXT, "mysql_stmt_free_result");
    if (stmt && stmt == cursor_result) {
        cursor_result = NULL;
        ++cursor_drains;
    }
    if (stmt && stmt == prepared_result) {
        prepared_result = NULL;
        ++results_released;
    }
    return next(stmt);
}

int mysql_stmt_fetch_column(MYSQL_STMT *stmt, MYSQL_BIND *bind, unsigned int column, unsigned long offset) {
    int (*next)(MYSQL_STMT *, MYSQL_BIND *, unsigned int, unsigned long) = dlsym(RTLD_NEXT, "mysql_stmt_fetch_column");
    const int result = next(stmt, bind, column, offset);
    if (prepared_fault && !result && results_stored == 2 && !strcmp(prepared_fault, "row")) armed = 1;
    return result;
}

int mysql_real_query(MYSQL *db, const char *sql, unsigned long length) {
    int (*next)(MYSQL *, const char *, unsigned long) = dlsym(RTLD_NEXT, "mysql_real_query");
    static const char boundary[] = "DO 0 /* scpp_prepared_rollback_boundary */";
    if (prepared_fault && length == sizeof(boundary) - 1 && !memcmp(sql, boundary, length)) {
        fprintf(stderr, "%u prepared results released before caller retry\n", results_released);
    }
    return next(db, sql, length);
}

__attribute__((destructor)) static void finish(void) {
    if (statements) {
        fprintf(stderr, "%u statements %u statement closes %u connection closes %d allocation denials\n",
            statement_opens, statement_closes, closes, failures);
        if (statement_opens != statement_closes) _Exit(83);
    }
    if (direct_cursor_trace) {
        fprintf(stderr, "%u/%u direct results %u buffered %u statement stores\n",
            direct_freed, direct_used, direct_buffered, direct_prepared);
    }
    if (deny_cursor_overflow) {
        fprintf(stderr, "%u binds %u drains %u stores %d allocation denials\n",
            cursor_binds, cursor_drains, cursor_stores, failures);
    }
    if (prepared_fault) {
        fprintf(stderr, "%u/%u metadata %u/%u prepared results %d allocation denials\n",
            metadata_closed, metadata_opened, results_released, results_stored, failures);
    }
    if (defaults || deny_allocation) {
        fprintf(stderr, "%u connects %u closes %u/%u results %d allocation denials\n", connects, closes, freed, stored, failures);
    }
}
