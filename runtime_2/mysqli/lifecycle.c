#include <limits.h>
#include <stdint.h>
#include <stddef.h>
#include <stdlib.h>
#include <string.h>

#include <mariadb/mysql.h>

_Static_assert(CHAR_BIT == 8 && sizeof(void *) == 8 && sizeof(unsigned long) == 8, "Connector/C LP64");
_Static_assert(sizeof(my_ulonglong) == 8 && sizeof(unsigned int) == 4, "Connector/C status words");
_Static_assert(MYSQL_STATUS_READY == 0 && SERVER_STATUS_IN_TRANS == 1 && SERVER_STATUS_AUTOCOMMIT == 2,
    "Connector/C cached server status");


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

int64_t scpp_mysqli_begin_transaction(int64_t token) { return mysql_query(connection(token), "START TRANSACTION") == 0; }

int64_t scpp_mysqli_commit(int64_t token) { return mysql_commit(connection(token)) == 0; }

int64_t scpp_mysqli_rollback(int64_t token) { return mysql_rollback(connection(token)) == 0; }

int64_t scpp_mysqli_transaction_status(int64_t token) {
    MYSQL *mysql = connection(token);
    unsigned int flags;
    if (mysql->status != MYSQL_STATUS_READY || mariadb_get_infov(mysql, MARIADB_CONNECTION_SERVER_STATUS, &flags)
        || (flags & SERVER_MORE_RESULTS_EXIST)) return -1;
    return flags;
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

_Static_assert(_Generic(&mysql_stmt_prepare, int (*)(MYSQL_STMT *, const char *, unsigned long): 1, default: 0),
    "Connector/C counted statement ABI");

static MYSQL_STMT *statement(int64_t token) { return (MYSQL_STMT *)(uintptr_t)token; }

int64_t scpp_mysqli_stmt_init(int64_t token) { return (int64_t)(uintptr_t)mysql_stmt_init(connection(token)); }

int64_t scpp_mysqli_stmt_prepare(int64_t token, const char *sql, size_t length) {
    return mysql_stmt_prepare(statement(token), sql, length) == 0;
}

void scpp_mysqli_stmt_close(int64_t token) { (void)mysql_stmt_close(statement(token)); }

void scpp_mysqli_stmt_free_result(int64_t token) { (void)mysql_stmt_free_result(statement(token)); }

int64_t scpp_mysqli_stmt_param_count(int64_t token) { return (int64_t)mysql_stmt_param_count(statement(token)); }

int64_t scpp_mysqli_stmt_execute(int64_t token) { return mysql_stmt_execute(statement(token)) == 0; }

int64_t scpp_mysqli_stmt_errno(int64_t token) { return mysql_stmt_errno(statement(token)); }

const char *scpp_mysqli_stmt_error(int64_t token) { return mysql_stmt_error(statement(token)); }

int64_t scpp_mysqli_stmt_insert_id(int64_t token) { return (int64_t)mysql_stmt_insert_id(statement(token)); }

int64_t scpp_mysqli_stmt_affected_rows(int64_t token) { return (int64_t)mysql_stmt_affected_rows(statement(token)); }

int64_t scpp_mysqli_stmt_field_count(int64_t token) { return mysql_stmt_field_count(statement(token)); }

enum { SCPP_MYSQLI_CELL_BYTES = 128 };
_Static_assert(MYSQL_TYPE_FLOAT == 4 && MYSQL_TYPE_DOUBLE == 5, "Connector/C floating column types");
_Static_assert(sizeof(double) == sizeof(int64_t) && sizeof(my_bool) == 1, "Connector/C prepared row slots");

struct scpp_mysqli_prepared_column {
    char bytes[SCPP_MYSQLI_CELL_BYTES + 1];
    double real;
    unsigned long length;
    my_bool null;
};

struct scpp_mysqli_prepared_reader {
    MYSQL_STMT *stmt;
    MYSQL_RES *metadata;
    MYSQL_BIND *bindings;
    struct scpp_mysqli_prepared_column *columns;
    unsigned int width;
    char *overflow;
    size_t overflow_capacity;
};

static struct scpp_mysqli_prepared_reader *prepared_reader(int64_t token) {
    return (struct scpp_mysqli_prepared_reader *)(uintptr_t)token;
}

static void release_prepared_reader(struct scpp_mysqli_prepared_reader *reader) {
    mysql_free_result(reader->metadata);
    free(reader->overflow);
    free(reader->bindings);
    free(reader->columns);
    free(reader);
}

int64_t scpp_mysqli_stmt_reader(int64_t token, int64_t *diagnostic) {
    MYSQL_STMT *stmt = statement(token);
    *diagnostic = 1;
    MYSQL_RES *meta = mysql_stmt_result_metadata(stmt);
    if (!meta) return 0;
    if (mysql_stmt_store_result(stmt)) {
        mysql_free_result(meta);
        return 0;
    }
    const unsigned int count = mysql_num_fields(meta);
    struct scpp_mysqli_prepared_reader *reader = calloc(1, sizeof(*reader));
    if (!reader) {
        mysql_free_result(meta);
        *diagnostic = -1;
        return 0;
    }
    reader->metadata = meta;
    reader->stmt = stmt;
    reader->width = count;
    reader->bindings = calloc(count, sizeof(*reader->bindings));
    reader->columns = calloc(count, sizeof(*reader->columns));
    if (!reader->bindings || !reader->columns) {
        release_prepared_reader(reader);
        *diagnostic = -1;
        return 0;
    }

    MYSQL_FIELD *fields = mysql_fetch_fields(meta);
    for (unsigned int i = 0; i < count; ++i) {
        const enum enum_field_types type = fields[i].type;
        struct scpp_mysqli_prepared_column *column = &reader->columns[i];
        MYSQL_BIND *bind = &reader->bindings[i];
        if (type == MYSQL_TYPE_FLOAT || type == MYSQL_TYPE_DOUBLE) {
            bind->buffer_type = MYSQL_TYPE_DOUBLE;
            bind->buffer = &column->real;
            bind->buffer_length = sizeof(column->real);
        } else {
            bind->buffer_type = MYSQL_TYPE_STRING;
            bind->buffer = column->bytes;
            bind->buffer_length = SCPP_MYSQLI_CELL_BYTES;
        }
        bind->length = &column->length;
        bind->is_null = &column->null;
    }
    if (mysql_stmt_bind_result(stmt, reader->bindings)) {
        release_prepared_reader(reader);
        return 0;
    }
    *diagnostic = 0;
    return (int64_t)(uintptr_t)reader;
}

void scpp_mysqli_stmt_reader_close(int64_t token) { release_prepared_reader(prepared_reader(token)); }

int64_t scpp_mysqli_stmt_reader_width(int64_t token) { return prepared_reader(token)->width; }

int64_t scpp_mysqli_stmt_reader_next(int64_t token) {
    const int status = mysql_stmt_fetch(prepared_reader(token)->stmt);
    if (status == 0 || status == MYSQL_DATA_TRUNCATED) return 1;
    return status == MYSQL_NO_DATA ? 0 : -1;
}

int64_t scpp_mysqli_stmt_reader_type(int64_t token, int64_t index) {
    return mysql_fetch_fields(prepared_reader(token)->metadata)[index].type;
}

int64_t scpp_mysqli_stmt_reader_null(int64_t token, int64_t index) {
    return prepared_reader(token)->columns[index].null != 0;
}

int64_t scpp_mysqli_stmt_reader_real_bits(int64_t token, int64_t index) {
    int64_t bits;
    memcpy(&bits, &prepared_reader(token)->columns[index].real, sizeof(bits));
    return bits;
}

const char *scpp_mysqli_stmt_reader_name(int64_t token, int64_t index, int64_t *length) {
    MYSQL_FIELD *field = &mysql_fetch_fields(prepared_reader(token)->metadata)[index];
    *length = field->name_length;
    return field->name;
}

const char *scpp_mysqli_stmt_reader_bytes(int64_t token, int64_t index, int64_t *diagnostic, int64_t *length) {
    struct scpp_mysqli_prepared_reader *reader = prepared_reader(token);
    struct scpp_mysqli_prepared_column *column = &reader->columns[index];
    const unsigned long count = column->length;
    *diagnostic = 0;
    *length = 0;
    if (count <= SCPP_MYSQLI_CELL_BYTES) {
        column->bytes[count] = 0;
        *length = (int64_t)count;
        return column->bytes;
    }
    if (count >= INT64_MAX) {
        *diagnostic = -1;
        return "";
    }
    if (count >= reader->overflow_capacity) {
        char *bytes = realloc(reader->overflow, count + 1);
        if (!bytes) {
            *diagnostic = -1;
            return "";
        }
        reader->overflow = bytes;
        reader->overflow_capacity = count + 1;
    }
    MYSQL_BIND bind = reader->bindings[index];
    bind.buffer = reader->overflow;
    bind.buffer_length = count;
    if (mysql_stmt_fetch_column(reader->stmt, &bind, (unsigned int)index, 0)) {
        *diagnostic = 1;
        return "";
    }
    reader->overflow[count] = 0;
    *length = (int64_t)count;
    return reader->overflow;
}
