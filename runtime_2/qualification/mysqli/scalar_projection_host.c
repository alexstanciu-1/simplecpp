/* Observe the private Connector/C adapters without a server or a Simple C++ value layout. */
#include <assert.h>
#include <stdint.h>
#include <string.h>

#include <mariadb/mysql.h>

int64_t scpp_mysqli_id_slice_execute(int64_t, int64_t, int64_t, int64_t, const char *, int64_t, int64_t);
int64_t scpp_mysqli_retained_stage(const char *, int64_t, int64_t, int64_t);
int64_t scpp_mysqli_retained_capture(int64_t);
int64_t scpp_mysqli_values_capture(const char *, int64_t, const void *,
    int64_t (*)(const void *, int64_t, uint64_t *, const char **, unsigned long *));
int64_t scpp_mysqli_bound_execute(int64_t, int64_t);
void scpp_mysqli_bind_storage_drop(int64_t);
const char *scpp_mysqli_buffered_bytes(int64_t, int64_t, int64_t, int64_t *, int64_t *);

struct expected_value {
    enum enum_field_types type;
    int64_t integer;
    double real;
    const char *bytes;
    unsigned long length;
};

static MYSQL_STMT stmt;
static MYSQL_RES rows;
static const struct expected_value *expected;
static size_t width;
static unsigned bind_calls, exec_calls;
static unsigned long field_lengths[] = {99, 0, 3};

my_bool mysql_stmt_bind_param(MYSQL_STMT *statement, MYSQL_BIND *values) {
    assert(statement == &stmt);
    for (size_t i = 0; i < width; ++i) {
        const struct expected_value *value = &expected[i];
        assert(values[i].buffer_type == value->type && values[i].buffer_length == value->length);
        switch (value->type) {
        case MYSQL_TYPE_LONGLONG:
            assert(memcmp(values[i].buffer, &value->integer, sizeof(value->integer)) == 0);
            break;
        case MYSQL_TYPE_DOUBLE:
            assert(memcmp(values[i].buffer, &value->real, sizeof(value->real)) == 0);
            break;
        case MYSQL_TYPE_STRING: case MYSQL_TYPE_BLOB:
            assert(values[i].buffer && memcmp(values[i].buffer, value->bytes, value->length) == 0);
            break;
        case MYSQL_TYPE_NULL:
            assert(!values[i].buffer);
            break;
        default:
            assert(0);
        }
    }
    ++bind_calls;
    return 0;
}

int mysql_stmt_execute(MYSQL_STMT *statement) {
    assert(statement == &stmt && bind_calls == exec_calls + 1);
    ++exec_calls;
    return 0;
}

unsigned long *mysql_fetch_lengths(MYSQL_RES *result) {
    assert(result == &rows);
    return field_lengths;
}

static int64_t token(const void *p) { return (int64_t)(uintptr_t)p; }

static void check_fields(void) {
    char *fields[] = {NULL, "", "A\0B"};
    int64_t is_null, size;
    const char *bytes = scpp_mysqli_buffered_bytes(token(&rows), token(fields), 0, &is_null, &size);
    assert(bytes && is_null == 1 && size == 0);
    bytes = scpp_mysqli_buffered_bytes(token(&rows), token(fields), 1, &is_null, &size);
    assert(bytes && is_null == 0 && size == 0);
    bytes = scpp_mysqli_buffered_bytes(token(&rows), token(fields), 2, &is_null, &size);
    assert(bytes && is_null == 0 && size == 3 && memcmp(bytes, "A\0B", 3) == 0);
}

struct tail_value {
    uint64_t kind;
    union { int64_t integer; double real; } number;
    const char *data;
    unsigned long size;
};

static void check_typed(void) {
    const int64_t ids[] = {-4, 17, -8};
    struct tail_value tail[] = {
        {.kind = 0, .number.integer = -9}, {.kind = 1, .number.real = -0.0},
        {.kind = 2, .data = ""}, {.kind = 2, .data = "A\0B", .size = 3}, {.kind = 3},
    };
    const struct expected_value values[] = {
        {.type = MYSQL_TYPE_LONGLONG, .integer = 17}, {.type = MYSQL_TYPE_LONGLONG, .integer = -9},
        {.type = MYSQL_TYPE_DOUBLE, .real = -0.0}, {.type = MYSQL_TYPE_STRING, .bytes = ""},
        {.type = MYSQL_TYPE_BLOB, .bytes = "A\0B", .length = 3}, {.type = MYSQL_TYPE_NULL},
    };
    expected = values;
    width = sizeof(values) / sizeof(*values);
    assert(scpp_mysqli_id_slice_execute(token(&stmt), token(ids), 1, 1, "idsbd", token(tail), 5) == 1);
    assert(scpp_mysqli_id_slice_execute(token(&stmt), token(ids), 1, 1, "idsb?", token(tail), 5) == -2);
    tail[1].kind = 8;
    assert(scpp_mysqli_id_slice_execute(token(&stmt), token(ids), 1, 1, "idsbd", token(tail), 5) == -1);
}

struct slot { uint64_t kind; const void *address; };
struct sample { int64_t kind; uint64_t bits; const char *data; unsigned long length; };

static void project_text(const void *slot, const char **bytes, unsigned long *length) {
    const struct sample *current = slot;
    *bytes = current->data;
    *length = current->length;
}

static int64_t project_box(const void *slot, uint64_t *bits, const char **bytes, unsigned long *length) {
    const struct sample *current = slot;
    if (current->kind == 's') project_text(slot, bytes, length);
    if (current->kind == 'd' || current->kind == 'i') *bits = current->bits;
    return current->kind;
}

static int64_t project_row(const void *slots, int64_t index, uint64_t *bits, const char **bytes, unsigned long *length) {
    return project_box(&((const struct sample *)slots)[index], bits, bytes, length);
}

static void execute_capture(int64_t capture, const struct expected_value *values) {
    assert(capture > 0);
    expected = values;
    width = 4;
    assert(scpp_mysqli_bound_execute(token(&stmt), capture) == 1);
    scpp_mysqli_bind_storage_drop(capture);
}

static void check_boxed_and_retained(void) {
    const struct expected_value first[] = {
        {.type = MYSQL_TYPE_LONGLONG, .integer = 23}, {.type = MYSQL_TYPE_DOUBLE, .real = -0.0},
        {.type = MYSQL_TYPE_STRING, .bytes = ""}, {.type = MYSQL_TYPE_BLOB, .bytes = "A\0B", .length = 3},
    };
    struct sample boxed[] = {
        {.kind = 'i', .bits = 23}, {.kind = 'd', .bits = UINT64_C(0x8000000000000000)},
        {.kind = 's', .data = ""}, {.kind = 's', .data = "A\0B", .length = 3},
    };
    execute_capture(scpp_mysqli_values_capture("idsb", 4, boxed, project_row), first);
    assert(scpp_mysqli_values_capture("ids?", 4, boxed, project_row) == -2);
    assert(scpp_mysqli_values_capture("idsi", 4, boxed, project_row) == -1);

    int64_t integer = 23;
    double real = -0.0;
    struct sample text = boxed[2], mixed = boxed[3];
    const struct slot slots[] = {{'i', &integer}, {'d', &real}, {'s', &text}, {'m', &mixed}};
    const struct {
        void (*text)(const void *, const char **, unsigned long *);
        int64_t (*mixed)(const void *, uint64_t *, const char **, unsigned long *);
    } views = {project_text, project_box};
    const int64_t retained = scpp_mysqli_retained_stage("idsb", token(slots), 4, token(&views));
    assert(retained > 0);
    execute_capture(scpp_mysqli_retained_capture(retained), first);
    integer = -99;
    real = 12.5;
    text = (struct sample){.kind = 's', .data = "C\0D", .length = 3};
    mixed.kind = 'i';
    assert(scpp_mysqli_retained_capture(retained) == -1);
    mixed.kind = 'n';
    const struct expected_value second[] = {
        {.type = MYSQL_TYPE_LONGLONG, .integer = -99}, {.type = MYSQL_TYPE_DOUBLE, .real = 12.5},
        {.type = MYSQL_TYPE_STRING, .bytes = "C\0D", .length = 3}, {.type = MYSQL_TYPE_NULL},
    };
    execute_capture(scpp_mysqli_retained_capture(retained), second);
    scpp_mysqli_bind_storage_drop(retained);

    boxed[0].bits = (uint64_t)integer;
    memcpy(&boxed[1].bits, &real, sizeof(real));
    boxed[2] = text;
    boxed[3] = mixed;
    execute_capture(scpp_mysqli_values_capture("idsb", 4, boxed, project_row), second);
}

int main(void) {
    check_fields();
    check_typed();
    check_boxed_and_retained();
    assert(bind_calls == 5 && exec_calls == 5);
}
