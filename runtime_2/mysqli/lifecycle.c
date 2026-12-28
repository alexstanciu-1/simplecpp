#include <limits.h>
#include <stdint.h>
#include <stddef.h>
#include <stdlib.h>
#include <string.h>

#include <mariadb/mysql.h>
#include <mariadb/errmsg.h>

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
    int64_t integer;
    double real;
    unsigned long length;
    my_bool null, truncated;
    char *overflow;
    size_t overflow_capacity;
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
    if (reader->metadata) mysql_free_result(reader->metadata);
    if (reader->columns) {
        for (unsigned int i = 0; i < reader->width; ++i) free(reader->columns[i].overflow);
    }
    free(reader->overflow);
    free(reader->bindings);
    free(reader->columns);
    free(reader);
}

static struct scpp_mysqli_prepared_reader *new_prepared_reader(
    MYSQL_STMT *stmt, MYSQL_RES *metadata, unsigned int width, int64_t *diagnostic) {
    struct scpp_mysqli_prepared_reader *reader = calloc(1, sizeof(*reader));
    if (!reader) {
        if (metadata) mysql_free_result(metadata);
        *diagnostic = -1;
        return NULL;
    }
    reader->metadata = metadata;
    reader->stmt = stmt;
    reader->width = width;
    reader->bindings = calloc(width, sizeof(*reader->bindings));
    reader->columns = calloc(width, sizeof(*reader->columns));
    if (!reader->bindings || !reader->columns) {
        release_prepared_reader(reader);
        *diagnostic = -1;
        return NULL;
    }
    return reader;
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
    struct scpp_mysqli_prepared_reader *reader = new_prepared_reader(stmt, meta, count, diagnostic);
    if (!reader) return 0;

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

/* Copy a complete long cell into storage owned by the active reader. */
static int prepared_overflow(struct scpp_mysqli_prepared_reader *reader, unsigned int index, char **bytes, size_t *capacity) {
    const unsigned long count = reader->columns[index].length;
    if (count >= INT64_MAX) return -1;
    if (count >= *capacity) {
        char *allocated = realloc(*bytes, count + 1);
        if (!allocated) return -1;
        *bytes = allocated;
        *capacity = count + 1;
    }
    MYSQL_BIND bind = reader->bindings[index];
    bind.buffer = *bytes;
    bind.buffer_length = count;
    if (mysql_stmt_fetch_column(reader->stmt, &bind, index, 0)) return 1;
    (*bytes)[count] = 0;
    return 0;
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
    *diagnostic = prepared_overflow(reader, (unsigned int)index, &reader->overflow, &reader->overflow_capacity);
    if (*diagnostic) return "";
    *length = (int64_t)count;
    return reader->overflow;
}

int64_t scpp_mysqli_stmt_typed_reader(int64_t token, const char *codes, int64_t width, int64_t *diagnostic) {
    MYSQL_STMT *stmt = statement(token);
    *diagnostic = 1;
    struct scpp_mysqli_prepared_reader *reader = new_prepared_reader(stmt, NULL, (unsigned int)width, diagnostic);
    if (!reader) return 0;
    for (unsigned int i = 0; i < reader->width; ++i) {
        struct scpp_mysqli_prepared_column *column = &reader->columns[i];
        MYSQL_BIND *bind = &reader->bindings[i];
        if (codes[i] == 'i') {
            bind->buffer_type = MYSQL_TYPE_LONGLONG;
            bind->buffer = &column->integer;
            bind->buffer_length = sizeof(column->integer);
        } else if (codes[i] == 'd') {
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
        bind->error = &column->truncated;
    }
    if (mysql_stmt_bind_result(stmt, reader->bindings)) {
        release_prepared_reader(reader);
        return 0;
    }
    *diagnostic = 0;
    return (int64_t)(uintptr_t)reader;
}

int64_t scpp_mysqli_stmt_typed_next(int64_t token) {
    struct scpp_mysqli_prepared_reader *reader = prepared_reader(token);
    const int64_t next = scpp_mysqli_stmt_reader_next(token);
    if (next != 1) return next;
    for (unsigned int i = 0; i < reader->width; ++i) {
        struct scpp_mysqli_prepared_column *column = &reader->columns[i];
        if (column->null) continue;
        if (reader->bindings[i].buffer_type == MYSQL_TYPE_STRING && column->length > SCPP_MYSQLI_CELL_BYTES) {
            const int copied = prepared_overflow(reader, i, &column->overflow, &column->overflow_capacity);
            if (copied) return copied < 0 ? -3 : -1;
        } else if (column->truncated) {
            return -2;
        }
    }
    return 1;
}

int64_t scpp_mysqli_stmt_typed_int(int64_t token, int64_t index) {
    return prepared_reader(token)->columns[index].integer;
}

const char *scpp_mysqli_stmt_typed_string(int64_t token, int64_t index, int64_t *length) {
    struct scpp_mysqli_prepared_column *column = &prepared_reader(token)->columns[index];
    *length = (int64_t)column->length;
    if (column->length > SCPP_MYSQLI_CELL_BYTES) return column->overflow;
    column->bytes[column->length] = 0;
    return column->bytes;
}

int64_t scpp_mysqli_stmt_free_checked(int64_t token) { return mysql_stmt_free_result(statement(token)); }
int64_t scpp_mysqli_stmt_more_results(int64_t token) { return mysql_stmt_more_results(statement(token)) != 0; }
int64_t scpp_mysqli_stmt_next_result(int64_t token) { return mysql_stmt_next_result(statement(token)); }

_Static_assert(CR_COMMANDS_OUT_OF_SYNC == 2014 && CR_STMT_CLOSED == 2056 && CR_UNKNOWN_ERROR == 2000
    && CR_UNSUPPORTED_PARAM_TYPE == 2036, "Connector/C cursor status words");

double scpp_mysqli_stmt_typed_float(int64_t token, int64_t index) {
    return prepared_reader(token)->columns[index].real;
}
