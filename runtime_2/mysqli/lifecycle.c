#define _GNU_SOURCE
#include <limits.h>
#include <errno.h>
#include <locale.h>
#if defined(__APPLE__)
#include <xlocale.h>
#endif
#include <math.h>
#include <stdint.h>
#include <stddef.h>
#include <stdbool.h>
#include <stdlib.h>
#include <string.h>

#include <mariadb/mysql.h>
#include <mariadb/errmsg.h>

_Static_assert(CHAR_BIT == 8 && sizeof(void *) == 8 && sizeof(size_t) == 8, "Connector/C host words");
#ifdef _WIN32
_Static_assert(sizeof(unsigned long) == 4, "Connector/C LLP64");
typedef _locale_t scpp_numeric_locale;
#define scpp_new_locale() _create_locale(LC_NUMERIC, "C")
#define scpp_drop_locale _free_locale
#define scpp_parse_real _strtod_l
#else
_Static_assert(sizeof(unsigned long) == 8, "Connector/C LP64");
typedef locale_t scpp_numeric_locale;
#define scpp_new_locale() newlocale(LC_NUMERIC_MASK, "C", NULL)
#define scpp_drop_locale freelocale
#define scpp_parse_real strtod_l
#endif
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
    if (length > ULONG_MAX || mysql_real_query(mysql, sql, (unsigned long)length)) return 0;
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
    return length <= ULONG_MAX && mysql_stmt_prepare(statement(token), sql, (unsigned long)length) == 0;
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

static const char *result_column_name(MYSQL_RES *result, int64_t index, int64_t *length) {
    const MYSQL_FIELD *field = &mysql_fetch_fields(result)[index];
    *length = field->name_length;
    return field->name;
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

static int64_t open_metadata_reader(int64_t token, int64_t *diagnostic, bool buffered) {
    MYSQL_STMT *stmt = statement(token);
    *diagnostic = 1;
    MYSQL_RES *meta = mysql_stmt_result_metadata(stmt);
    if (!meta) return 0;
    if (buffered && mysql_stmt_store_result(stmt)) {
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

int64_t scpp_mysqli_stmt_reader(int64_t token, int64_t *diagnostic) {
    return open_metadata_reader(token, diagnostic, true);
}

int64_t scpp_mysqli_stmt_stream_reader(int64_t token, int64_t *diagnostic) {
    return open_metadata_reader(token, diagnostic, false);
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
    return result_column_name(prepared_reader(token)->metadata, index, length);
}

/* Copy a complete long cell into storage owned by the active reader. */
static int prepared_overflow(struct scpp_mysqli_prepared_reader *reader, unsigned int index, char **bytes, size_t *capacity) {
    const size_t count = reader->columns[index].length;
    if (count >= INT64_MAX) return -1;
    if (count >= *capacity) {
        char *allocated = realloc(*bytes, count + 1);
        if (!allocated) return -1;
        *bytes = allocated;
        *capacity = count + 1;
    }
    MYSQL_BIND bind = reader->bindings[index];
    bind.buffer = *bytes;
    bind.buffer_length = (unsigned long)count;
    if (mysql_stmt_fetch_column(reader->stmt, &bind, index, 0)) return 1;
    (*bytes)[count] = 0;
    return 0;
}

static const char *prepared_inline_bytes(struct scpp_mysqli_prepared_column *column) {
    column->bytes[column->length] = 0;
    return column->bytes;
}

const char *scpp_mysqli_stmt_reader_bytes(int64_t token, int64_t index, int64_t *diagnostic, int64_t *length) {
    struct scpp_mysqli_prepared_reader *reader = prepared_reader(token);
    struct scpp_mysqli_prepared_column *column = &reader->columns[index];
    const unsigned long count = column->length;
    *diagnostic = 0;
    *length = 0;
    if (count <= SCPP_MYSQLI_CELL_BYTES) {
        *length = (int64_t)count;
        return prepared_inline_bytes(column);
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
    return prepared_inline_bytes(column);
}

int64_t scpp_mysqli_stmt_free_checked(int64_t token) { return mysql_stmt_free_result(statement(token)); }
int64_t scpp_mysqli_stmt_more_results(int64_t token) { return mysql_stmt_more_results(statement(token)) != 0; }
int64_t scpp_mysqli_stmt_next_result(int64_t token) { return mysql_stmt_next_result(statement(token)); }

_Static_assert(CR_COMMANDS_OUT_OF_SYNC == 2014 && CR_STMT_CLOSED == 2056 && CR_UNKNOWN_ERROR == 2000
    && CR_UNSUPPORTED_PARAM_TYPE == 2036, "Connector/C cursor status words");

double scpp_mysqli_stmt_typed_float(int64_t token, int64_t index) {
    return prepared_reader(token)->columns[index].real;
}

/* The direct stream borrows one Connector/C row until advance or clear. */
union scpp_mysqli_direct_value { int64_t integer; double real; };

struct scpp_mysqli_direct_reader {
    MYSQL_RES *result;
    MYSQL_ROW row;
    const unsigned long *lengths;
    scpp_numeric_locale numeric_locale;
    union scpp_mysqli_direct_value values[];
};

_Static_assert(_Generic(&mysql_use_result, MYSQL_RES *(*)(MYSQL *): 1, default: 0)
    && _Generic(&mysql_fetch_row, MYSQL_ROW (*)(MYSQL_RES *): 1, default: 0)
    && _Generic(&mysql_fetch_lengths, unsigned long *(*)(MYSQL_RES *): 1, default: 0)
    && _Generic(&mysql_fetch_fields, MYSQL_FIELD *(*)(MYSQL_RES *): 1, default: 0), "Connector/C direct row ABI");

static struct scpp_mysqli_direct_reader *direct_reader(int64_t token) {
    return (struct scpp_mysqli_direct_reader *)(uintptr_t)token;
}

int64_t scpp_mysqli_direct_reader(int64_t width) {
    if (width <= 0 || (uint64_t)width > (SIZE_MAX - sizeof(struct scpp_mysqli_direct_reader))
        / sizeof(union scpp_mysqli_direct_value)) return 0;
    return (int64_t)(uintptr_t)calloc(1, sizeof(struct scpp_mysqli_direct_reader)
        + (size_t)width * sizeof(union scpp_mysqli_direct_value));
}

void scpp_mysqli_direct_dispose(int64_t token) {
    struct scpp_mysqli_direct_reader *reader = direct_reader(token);
    if (reader->numeric_locale) scpp_drop_locale(reader->numeric_locale);
    free(reader);
}

int64_t scpp_mysqli_direct_send(int64_t token, const char *sql, size_t count) {
    return count <= ULONG_MAX && mysql_real_query(connection(token), sql, (unsigned long)count) == 0;
}

int64_t scpp_mysqli_direct_fields(int64_t token) { return mysql_field_count(connection(token)); }
int64_t scpp_mysqli_direct_more(int64_t token) { return mysql_more_results(connection(token)) != 0; }
int64_t scpp_mysqli_direct_next_result(int64_t token) { return mysql_next_result(connection(token)); }

int64_t scpp_mysqli_direct_use(int64_t token, int64_t db) {
    struct scpp_mysqli_direct_reader *reader = direct_reader(token);
    reader->result = mysql_use_result(connection(db));
    return reader->result ? mysql_num_fields(reader->result) : -1;
}

int64_t scpp_mysqli_direct_clear(int64_t token) {
    struct scpp_mysqli_direct_reader *reader = direct_reader(token);
    if (!reader->result) return 0;
    mysql_free_result(reader->result);
    reader->result = NULL;
    reader->row = NULL;
    reader->lengths = NULL;
    return 1;
}

static int direct_integer(const char *data, size_t length, int bit, int64_t *out) {
    uint64_t magnitude = 0;
    if (bit) {
        if (length > 8 || (length == 8 && (unsigned char)data[0] >= 128)) return 0;
        for (size_t i = 0; i < length; ++i) magnitude = (magnitude << 8) | (unsigned char)data[i];
        *out = (int64_t)magnitude;
        return 1;
    }
    const int negative = length && data[0] == '-';
    const uint64_t limit = (uint64_t)INT64_MAX + (unsigned int)negative;
    if (length == (size_t)negative) return 0;
    for (size_t i = (size_t)negative; i < length; ++i) {
        const unsigned int digit = (unsigned char)data[i] - (unsigned int)'0';
        if (digit > 9 || magnitude > (limit - digit) / 10) return 0;
        magnitude = magnitude * 10 + digit;
    }
    *out = magnitude == (uint64_t)INT64_MAX + 1 ? INT64_MIN :
        negative ? -(int64_t)magnitude : (int64_t)magnitude;
    return 1;
}

int64_t scpp_mysqli_buffered_width(int64_t token) { return mysql_num_fields(buffered_result(token)); }

int64_t scpp_mysqli_buffered_type(int64_t token, int64_t index) {
    return mysql_fetch_fields(buffered_result(token))[index].type;
}

const char *scpp_mysqli_buffered_name(int64_t token, int64_t index, int64_t *length) {
    return result_column_name(buffered_result(token), index, length);
}

int64_t scpp_mysqli_buffered_next(int64_t token) {
    return (int64_t)(uintptr_t)mysql_fetch_row(buffered_result(token));
}

/* A null pointer marks SQL NULL. A nonnull pointer with zero bytes marks an empty value. */
static int64_t row_byte_count(const char *data, const unsigned long *lengths, int64_t index) {
    return data ? (int64_t)lengths[index] : 0;
}

const char *scpp_mysqli_buffered_bytes(int64_t token, int64_t row, int64_t index, int64_t *is_null, int64_t *length) {
    const char *data = ((MYSQL_ROW)(uintptr_t)row)[index];
    const unsigned long *lengths = data ? mysql_fetch_lengths(buffered_result(token)) : NULL;
    *is_null = data == NULL;
    *length = row_byte_count(data, lengths, index);
    return data ? data : "";
}

int64_t scpp_mysqli_buffered_classify(int64_t type, const char *bytes, size_t length, int64_t *bits) {
    if (type == MYSQL_TYPE_BIT && length == 1) {
        *bits = (unsigned char)bytes[0];
        return 1;
    }
    switch (type) {
        case MYSQL_TYPE_TINY: case MYSQL_TYPE_SHORT: case MYSQL_TYPE_LONG:
        case MYSQL_TYPE_INT24: case MYSQL_TYPE_YEAR: case MYSQL_TYPE_LONGLONG:
            if (direct_integer(bytes, length, 0, bits)) return 1;
            break;
        case MYSQL_TYPE_FLOAT: case MYSQL_TYPE_DOUBLE: case MYSQL_TYPE_DECIMAL: case MYSQL_TYPE_NEWDECIMAL: {
            char *end;
            errno = 0;
            double number = strtod(bytes, &end);
            if (!errno && end == bytes + length) {
                memcpy(bits, &number, sizeof(number));
                return 2;
            }
            break;
        }
        default:
            break;
    }
    return 3;
}

int64_t scpp_mysqli_direct_next(int64_t token, const char *codes, int64_t width) {
    struct scpp_mysqli_direct_reader *reader = direct_reader(token);
    reader->row = mysql_fetch_row(reader->result);
    if (!reader->row) return 0;
    reader->lengths = mysql_fetch_lengths(reader->result);
    const MYSQL_FIELD *fields = mysql_fetch_fields(reader->result);
    for (int64_t i = 0; i < width; ++i) {
        const char *data = reader->row[i];
        if (!data) continue;
        const size_t count = reader->lengths[i];
        if (codes[i] == 'i' && !direct_integer(data, count, fields[i].type == MYSQL_TYPE_BIT, &reader->values[i].integer))
            return -2;
        if (codes[i] == 'd') {
            if (!reader->numeric_locale) {
                reader->numeric_locale = scpp_new_locale();
                if (!reader->numeric_locale) return -3;
            }
            char *end;
            errno = 0;
            const double parsed = scpp_parse_real(data, &end, reader->numeric_locale);
            if (!count || end != data + count || errno || !isfinite(parsed)) return -2;
            reader->values[i].real = parsed;
        }
    }
    return 1;
}

int64_t scpp_mysqli_direct_null(int64_t token, int64_t index) { return direct_reader(token)->row[index] == NULL; }
int64_t scpp_mysqli_direct_int(int64_t token, int64_t index) { return direct_reader(token)->values[index].integer; }
double scpp_mysqli_direct_float(int64_t token, int64_t index) { return direct_reader(token)->values[index].real; }

const char *scpp_mysqli_direct_string(int64_t token, int64_t index, int64_t *length) {
    const struct scpp_mysqli_direct_reader *reader = direct_reader(token);
    const char *data = reader->row[index];
    *length = row_byte_count(data, reader->lengths, index);
    return data;
}

/* The compiler supplies addresses of prepared caller slots, never addresses of text payloads. */
struct scpp_mysqli_slot {
    uint64_t kind;
    const void *address;
};
typedef void (*scpp_mysqli_text_view)(const void *slot, const char **data, uint64_t *size);
typedef int64_t (*scpp_mysqli_mixed_view)(const void *slot, uint64_t *bits, const char **data, uint64_t *size);

enum { scpp_mysqli_mixed_slot = 0x100u };

struct scpp_mysqli_slot_views {
    scpp_mysqli_text_view text;
    scpp_mysqli_mixed_view mixed;
};


struct scpp_mysqli_retained {
    size_t count;
    struct scpp_mysqli_slot_views views;
    struct scpp_mysqli_slot slots[];
};

_Static_assert(sizeof(struct scpp_mysqli_slot) == 16 && offsetof(struct scpp_mysqli_slot, address) == 8,
    "mysqli private retained slot description");
_Static_assert(sizeof(MYSQL_BIND) % _Alignof(uint64_t) == 0, "mysqli bind scratch alignment");

static unsigned char scalar_code_kind(unsigned char code) {
    switch (code) {
    case 'i': case 'd': case 's': return code;
    case 'b': return 's';
    default: return 0;
    }
}

int64_t scpp_mysqli_retained_stage(const char *types, int64_t pack, int64_t count, int64_t text_view) {
    const struct scpp_mysqli_slot *slots = (const struct scpp_mysqli_slot *)(uintptr_t)pack;
    bool mixed = false;
    for (int64_t i = 0; i < count; ++i) {
        const unsigned char expected = scalar_code_kind((unsigned char)types[i]);
        const uint64_t kind = slots[i].kind;
        if (!expected || (kind != 'm' && kind != expected)) return -1;
        mixed |= kind == 'm';
    }
    if ((uint64_t)count > (SIZE_MAX - sizeof(struct scpp_mysqli_retained)) / sizeof(*slots)) return 0;
    struct scpp_mysqli_retained *retained = malloc(sizeof(*retained) + (size_t)count * sizeof(*slots));
    if (!retained) return 0;
    retained->count = (size_t)count;
    retained->views = mixed ? *(const struct scpp_mysqli_slot_views *)(uintptr_t)text_view
        : (struct scpp_mysqli_slot_views){.text = (scpp_mysqli_text_view)(uintptr_t)text_view};
    for (size_t i = 0; i < retained->count; ++i) {
        const uint64_t code = (unsigned char)types[i];
        retained->slots[i].kind = code | (slots[i].kind == 'm' ? scpp_mysqli_mixed_slot : 0u);
        retained->slots[i].address = slots[i].address;
    }
    return (int64_t)(uintptr_t)retained;
}

void scpp_mysqli_bind_storage_drop(int64_t token) { free((void *)(uintptr_t)token); }

static MYSQL_BIND *new_scalar_capture(size_t count) {
    if (count > SIZE_MAX / (sizeof(MYSQL_BIND) + sizeof(uint64_t))) return NULL;
    return calloc(count, sizeof(MYSQL_BIND) + sizeof(uint64_t));
}

/* The descriptor borrows its scalar or counted text until synchronous execution completes. */
static bool bind_scalar(MYSQL_BIND *bind, unsigned char code, unsigned char expected, int64_t kind,
                        void *number, const char *data, uint64_t length) {
    if (kind == 'n') {
        bind->buffer_type = MYSQL_TYPE_NULL;
        return true;
    }
    if (kind != expected) return false;
    if (expected == 'i' || expected == 'd') {
        bind->buffer = number;
        bind->buffer_type = expected == 'i' ? MYSQL_TYPE_LONGLONG : MYSQL_TYPE_DOUBLE;
    } else {
        bind->buffer = (void *)data;
        if (length > ULONG_MAX) return false;
        bind->buffer_length = (unsigned long)length;
        bind->buffer_type = code == 'b' ? MYSQL_TYPE_BLOB : MYSQL_TYPE_STRING;
    }
    return true;
}

int64_t scpp_mysqli_retained_capture(int64_t token) {
    const struct scpp_mysqli_retained *retained = (const struct scpp_mysqli_retained *)(uintptr_t)token;
    const size_t count = retained->count;
    MYSQL_BIND *bindings = new_scalar_capture(count);
    if (!bindings) return 0;
    uint64_t *bits = (uint64_t *)(bindings + count);
    for (size_t i = 0; i < count; ++i) {
        const struct scpp_mysqli_slot *slot = &retained->slots[i];
        MYSQL_BIND *bind = &bindings[i];
        const unsigned char code = (unsigned char)slot->kind;
        const unsigned char expected = scalar_code_kind(code);
        const char *data = NULL;
        uint64_t length = 0;
        int64_t kind = expected;
        if (slot->kind & scpp_mysqli_mixed_slot) {
            kind = retained->views.mixed(slot->address, &bits[i], &data, &length);
        } else if (expected == 'i' || expected == 'd') {
            memcpy(&bits[i], slot->address, sizeof(bits[i]));
        } else {
            retained->views.text(slot->address, &data, &length);
        }
        if (!bind_scalar(bind, code, expected, kind, &bits[i], data, length)) {
            free(bindings);
            return -1;
        }
    }
    return (int64_t)(uintptr_t)bindings;
}

typedef int64_t (*scpp_mysqli_boxed_row_view)(const void *rows, int64_t index, uint64_t *bits,
                                            const char **data, uint64_t *size);

int64_t scpp_mysqli_values_capture(const char *types, int64_t count, const void *rows,
                                  scpp_mysqli_boxed_row_view row_view) {
    MYSQL_BIND *bindings = new_scalar_capture((size_t)count);
    if (!bindings) return 0;
    uint64_t *bits = (uint64_t *)(bindings + count);
    for (int64_t i = 0; i < count; ++i) {
        const unsigned char code = types[i];
        const unsigned char expected = scalar_code_kind(code);
        if (!expected) {
            free(bindings);
            return -2;
        }
        const char *data = NULL;
        uint64_t length = 0;
        MYSQL_BIND *bind = &bindings[i];
        const int64_t kind = row_view(rows, i, &bits[i], &data, &length);
        if (!bind_scalar(bind, code, expected, kind, &bits[i], data, length)) {
            free(bindings);
            return -1;
        }
    }
    return (int64_t)(uintptr_t)bindings;
}

int64_t scpp_mysqli_bound_execute(int64_t token, int64_t capture) {
    MYSQL_STMT *stmt = statement(token);
    return mysql_stmt_bind_param(stmt, (MYSQL_BIND *)(uintptr_t)capture) == 0 && mysql_stmt_execute(stmt) == 0;
}

/* These are the published scalar-tail tag positions, with text already viewed by the caller. */
enum scpp_mysqli_value_kind { scpp_mysqli_integer, scpp_mysqli_real, scpp_mysqli_text, scpp_mysqli_null };

struct scpp_mysqli_value {
    uint64_t kind;
    union { int64_t integer; double real; } number;
    const char *data;
    uint64_t count;
};

_Static_assert(sizeof(struct scpp_mysqli_value) == 32 && offsetof(struct scpp_mysqli_value, number) == 8
    && offsetof(struct scpp_mysqli_value, data) == 16 && offsetof(struct scpp_mysqli_value, count) == 24,
    "mysqli private scalar-tail value");

int64_t scpp_mysqli_id_slice_execute(int64_t token, int64_t ids, int64_t offset, int64_t count,
    const char *types, int64_t tail, int64_t tail_count) {
    MYSQL_STMT *stmt = statement(token);
    const size_t total = (size_t)count + (size_t)tail_count;
    if (!total) return mysql_stmt_execute(stmt) == 0;
    MYSQL_BIND *bindings = calloc(total, sizeof(*bindings));
    if (!bindings) return -3;
    const int64_t *data = (const int64_t *)(uintptr_t)ids;
    const struct scpp_mysqli_value *values = (const struct scpp_mysqli_value *)(uintptr_t)tail;
    for (int64_t i = 0; i < count; ++i) {
        bindings[i].buffer_type = MYSQL_TYPE_LONGLONG;
        bindings[i].buffer = (void *)(data + offset + i);
    }
    int64_t result = -1;
    for (int64_t i = 0; i < tail_count; ++i) {
        static const unsigned char kinds[] = {
            [scpp_mysqli_integer] = 'i', [scpp_mysqli_real] = 'd',
            [scpp_mysqli_text] = 's', [scpp_mysqli_null] = 'n',
        };
        MYSQL_BIND *bind = &bindings[count + i];
        const unsigned char code = types[i];
        const unsigned char expected = scalar_code_kind(code);
        const struct scpp_mysqli_value *value = &values[i];
        if (!expected) {
            result = -2;
            goto finished;
        }
        if (value->kind >= sizeof(kinds) || !bind_scalar(bind, code, expected, kinds[value->kind],
                                                       (void *)&value->number, value->data, value->count)) {
            goto finished;
        }
    }
    result = mysql_stmt_bind_param(stmt, bindings) == 0 && mysql_stmt_execute(stmt) == 0;
finished:
    free(bindings);
    return result;
}

/* A column owns its immutable payloads. Row bind arrays only borrow them. */
struct scpp_mysqli_batch_cell {
    union { int64_t integer; double real; char *text; } payload;
    unsigned long length;
    my_bool is_null;
};

struct scpp_mysqli_batch_column {
    enum enum_field_types type;
    size_t count;
    struct scpp_mysqli_batch_cell cells[];
};

static struct scpp_mysqli_batch_column *batch_column(int64_t token) {
    return (struct scpp_mysqli_batch_column *)(uintptr_t)token;
}

static int batch_text(const struct scpp_mysqli_batch_column *column) {
    return column->type == MYSQL_TYPE_STRING || column->type == MYSQL_TYPE_BLOB;
}

int64_t scpp_mysqli_batch_column_new(int64_t kind, int64_t count) {
    if (count <= 0 || (uint64_t)count > (SIZE_MAX - sizeof(struct scpp_mysqli_batch_column))
        / sizeof(struct scpp_mysqli_batch_cell)) return 0;
    struct scpp_mysqli_batch_column *column = calloc(1, sizeof(*column) + (size_t)count * sizeof(*column->cells));
    if (!column) return 0;
    column->type = kind == 'i' ? MYSQL_TYPE_LONGLONG : kind == 'd' ? MYSQL_TYPE_DOUBLE
        : kind == 's' ? MYSQL_TYPE_STRING : MYSQL_TYPE_BLOB;
    column->count = (size_t)count;
    return (int64_t)(uintptr_t)column;
}

void scpp_mysqli_batch_column_drop(int64_t token) {
    if (!token) return;
    struct scpp_mysqli_batch_column *column = batch_column(token);
    if (batch_text(column)) {
        for (size_t i = 0; i < column->count; ++i) free(column->cells[i].payload.text);
    }
    free(column);
}

void scpp_mysqli_batch_column_int(int64_t token, int64_t row, int64_t value) {
    batch_column(token)->cells[row].payload.integer = value;
}

void scpp_mysqli_batch_column_real(int64_t token, int64_t row, uint64_t bits) {
    memcpy(&batch_column(token)->cells[row].payload.real, &bits, sizeof(bits));
}

int64_t scpp_mysqli_batch_column_text(int64_t token, int64_t row, const char *data, size_t count) {
    struct scpp_mysqli_batch_cell *cell = &batch_column(token)->cells[row];
    if (!count) return 1;
    if (count > ULONG_MAX) return 0;
    char *copy = malloc(count);
    if (!copy) return 0;
    memcpy(copy, data, count);
    cell->payload.text = copy;
    cell->length = (unsigned long)count;
    return 1;
}

void scpp_mysqli_batch_column_null(int64_t token, int64_t row) {
    batch_column(token)->cells[row].is_null = 1;
}

int64_t scpp_mysqli_batch_row_new(int64_t count) {
    return (int64_t)(uintptr_t)calloc((size_t)count, sizeof(MYSQL_BIND));
}

void scpp_mysqli_batch_stage(int64_t token, int64_t row, int64_t capture, int64_t index) {
    struct scpp_mysqli_batch_column *column = batch_column(token);
    struct scpp_mysqli_batch_cell *cell = &column->cells[row];
    MYSQL_BIND *bind = &((MYSQL_BIND *)(uintptr_t)capture)[index];
    bind->buffer_type = cell->is_null ? MYSQL_TYPE_NULL : column->type;
    switch (bind->buffer_type) {
    case MYSQL_TYPE_LONGLONG: bind->buffer = &cell->payload.integer; break;
    case MYSQL_TYPE_DOUBLE: bind->buffer = &cell->payload.real; break;
    case MYSQL_TYPE_STRING:
    case MYSQL_TYPE_BLOB:
        bind->buffer = cell->payload.text ? cell->payload.text : (void *)"";
        bind->buffer_length = cell->length;
        bind->length = &cell->length;
        break;
    default: break;
    }
}

_Static_assert(_Generic(&mysql_stmt_attr_set, my_bool (*)(MYSQL_STMT *, enum enum_stmt_attr_type, const void *): 1, default: 0)
    && STMT_ATTR_ARRAY_SIZE == 201 && STMT_INDICATOR_NONE == 0 && STMT_INDICATOR_NULL == 1,
    "Connector/C array binding ABI");
_Static_assert(sizeof(int64_t) == sizeof(double) && sizeof(void *) == sizeof(int64_t), "Connector/C array cells");

/* The capture owns the contiguous arrays, while their text pointers borrow the batch's snapshot. */
int64_t scpp_mysqli_batch_stage_bulk(int64_t token, int64_t capture, int64_t index) {
    const struct scpp_mysqli_batch_column *column = batch_column(token);
    const size_t count = column->count;
    const int text = batch_text(column);
    const size_t stride = sizeof(int64_t) + (text ? sizeof(unsigned long) : 0);
    if (count > SIZE_MAX / (stride + sizeof(char))) return 0;
    void *storage = malloc(count * (stride + sizeof(char)));
    if (!storage) return 0;

    MYSQL_BIND *bind = &((MYSQL_BIND *)(uintptr_t)capture)[index];
    bind->buffer = storage;
    bind->buffer_type = column->type;
    bind->u.indicator = (char *)storage + count * stride;
    if (text) {
        char **pointers = storage;
        bind->length = (unsigned long *)(pointers + count);
        bind->buffer_length = column->cells[0].length;
        for (size_t row = 0; row < count; ++row) {
            pointers[row] = column->cells[row].payload.text ? column->cells[row].payload.text : (char *)"";
            bind->length[row] = column->cells[row].length;
        }
    } else if (column->type == MYSQL_TYPE_LONGLONG) {
        int64_t *integers = storage;
        for (size_t row = 0; row < count; ++row) integers[row] = column->cells[row].payload.integer;
    } else {
        double *reals = storage;
        for (size_t row = 0; row < count; ++row) reals[row] = column->cells[row].payload.real;
    }
    for (size_t row = 0; row < count; ++row) {
        bind->u.indicator[row] = column->cells[row].is_null ? STMT_INDICATOR_NULL : STMT_INDICATOR_NONE;
    }
    return 1;
}

void scpp_mysqli_batch_bulk_drop(int64_t capture, int64_t columns) {
    MYSQL_BIND *bindings = (MYSQL_BIND *)(uintptr_t)capture;
    for (int64_t i = 0; i < columns; ++i) free(bindings[i].buffer);
    free(bindings);
}

int64_t scpp_mysqli_batch_array_size(int64_t token, int64_t rows) {
    const unsigned int size = (unsigned int)rows;
    return mysql_stmt_attr_set(statement(token), STMT_ATTR_ARRAY_SIZE, &size) == 0;
}
