#include <limits.h>
#include <stdint.h>
#include <stddef.h>

#include <mariadb/mysql.h>

_Static_assert(CHAR_BIT == 8 && sizeof(void *) == 8 && sizeof(unsigned long) == 8, "Connector/C LP64");
_Static_assert(sizeof(my_ulonglong) == 8 && sizeof(unsigned int) == 4, "Connector/C status words");

#define SCPP_UNSIGNED_ABI(symbol) _Generic(&(symbol), unsigned int (*)(MYSQL *): 1, default: 0)
_Static_assert(SCPP_UNSIGNED_ABI(mysql_errno) && SCPP_UNSIGNED_ABI(mysql_field_count), "Connector/C status ABI");
_Static_assert(_Generic(&mysql_real_query, int (*)(MYSQL *, const char *, unsigned long): 1, default: 0),
    "Connector/C counted query ABI");
_Static_assert(_Generic(&mysql_real_connect,
    MYSQL *(*)(MYSQL *, const char *, const char *, const char *, const char *, unsigned int,
        const char *, unsigned long): 1, default: 0), "Connector/C connection ABI");

static MYSQL *connection(int64_t token) { return (MYSQL *)(uintptr_t)token; }
static MYSQL_RES *buffered_result(int64_t token) { return (MYSQL_RES *)(uintptr_t)token; }

int64_t scpp_mysqli_init(void) { return (int64_t)(uintptr_t)mysql_init(NULL); }

int64_t scpp_mysqli_connect(int64_t token, const char *host, const char *user, const char *password,
    const char *database, int64_t port, const char *socket) {
    return mysql_real_connect(connection(token), host, user, password, database[0] ? database : NULL,
        (unsigned int)port, socket[0] ? socket : NULL, 0) != NULL;
}

void scpp_mysqli_close(int64_t token) { mysql_close(connection(token)); }

int64_t scpp_mysqli_errno(int64_t token) { return mysql_errno(connection(token)); }

const char *scpp_mysqli_error(int64_t token) { return mysql_error(connection(token)); }

int64_t scpp_mysqli_insert_id(int64_t token) { return (int64_t)mysql_insert_id(connection(token)); }

int64_t scpp_mysqli_affected_rows(int64_t token) { return (int64_t)mysql_affected_rows(connection(token)); }

int64_t scpp_mysqli_charset(int64_t token, const char *name) {
    return mysql_set_character_set(connection(token), name) == 0;
}

int64_t scpp_mysqli_query(int64_t token, const char *sql, size_t length, int64_t *result) {
    MYSQL *mysql = connection(token);
    *result = 0;
    if (mysql_real_query(mysql, sql, length)) return 0;
    if (!mysql_field_count(mysql)) return 1;
    MYSQL_RES *rows = mysql_store_result(mysql);
    if (!rows) return 0;
    *result = (int64_t)(uintptr_t)rows;
    return 2;
}

int64_t scpp_mysqli_num_rows(int64_t token) { return (int64_t)mysql_num_rows(buffered_result(token)); }

void scpp_mysqli_free_result(int64_t token) { mysql_free_result(buffered_result(token)); }
