#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdio.h>
#include <stdlib.h>
#include <mariadb/mysql.h>

static int defaults, deny_allocation, armed, failures;
static unsigned connects, closes, stored, freed;
static int statements, deny_registration;
static unsigned statement_opens, statement_closes, successful_prepares;
static struct { MYSQL *db; MYSQL_STMT *stmt; } live[16];

extern void *__libc_malloc(size_t size);

__attribute__((constructor)) static void activate(void) {
    defaults = getenv("SCPP_MYSQLI_DEFAULTS") != NULL;
    deny_allocation = getenv("SCPP_MYSQLI_RESULT_ALLOCATION") != NULL;
    deny_registration = getenv("SCPP_MYSQLI_STATEMENT_ALLOCATION") != NULL;
    statements = deny_registration || getenv("SCPP_MYSQLI_STATEMENTS") != NULL;
}

void *malloc(size_t size) {
    if (armed) {
        armed = 0;
        ++failures;
        return NULL;
    }
    return __libc_malloc(size);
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

MYSQL_RES *mysql_store_result(MYSQL *db) {
    MYSQL_RES *(*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_store_result");
    MYSQL_RES *rows = next(db);
    if (rows && ++stored == 2 && deny_allocation) armed = 1;
    return rows;
}

void mysql_free_result(MYSQL_RES *rows) {
    void (*next)(MYSQL_RES *) = dlsym(RTLD_NEXT, "mysql_free_result");
    if (rows) ++freed;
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

__attribute__((destructor)) static void finish(void) {
    if (statements) {
        fprintf(stderr, "%u statements %u statement closes %u connection closes %d allocation denials\n",
            statement_opens, statement_closes, closes, failures);
        if (statement_opens != statement_closes) _Exit(83);
    }
    if (defaults || deny_allocation) {
        fprintf(stderr, "%u connects %u closes %u/%u results %d allocation denials\n", connects, closes, freed, stored, failures);
    }
}
