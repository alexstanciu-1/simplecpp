#define _GNU_SOURCE
#include <dlfcn.h>
#include <mariadb/mysql.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

void *__libc_malloc(size_t size);

static unsigned closed, parsed, denied;
static int deny_next;

double strtod(const char *text, char **end) {
    double (*next)(const char *, char **) = dlsym(RTLD_NEXT, "strtod");
    if (getenv("SCPP_MYSQLI_BOX_COUNTS") && (!strcmp(text, "12.5") || !strcmp(text, "1.25"))) {
        if (closed) _exit(80);
        ++parsed;
    }
    return next(text, end);
}

void mysql_close(MYSQL *db) {
    void (*next)(MYSQL *) = dlsym(RTLD_NEXT, "mysql_close");
    next(db);
    ++closed;
    if (closed == 1 && getenv("SCPP_MYSQLI_BOX_ALLOC")) deny_next = 1;
}

void *malloc(size_t size) {
    if (deny_next) {
        deny_next = 0;
        ++denied;
        return NULL;
    }
    return __libc_malloc(size);
}

__attribute__((destructor)) static void report(void) {
    if (getenv("SCPP_MYSQLI_BOX_COUNTS")) fprintf(stderr, "parse %u close %u\n", parsed, closed);
    if (getenv("SCPP_MYSQLI_BOX_ALLOC")) fprintf(stderr, "row denied %u\n", denied);
}
