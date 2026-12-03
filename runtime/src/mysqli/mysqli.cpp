#include "batch.hpp"
#include "output_slots.hpp"
#include <mysql.h>
#include <errmsg.h>
#include "scpp/mysqli/bind_param.hpp"
#include "scpp/detail/trivial_append_cursor.hpp"
#include "scpp/mixed.hpp"
#include <atomic>
#include <cerrno>
#include <cstdlib>
#include <cmath>
#include <locale.h>
#include <charconv>
#include <memory>
#include <set>
#include <string>
#include <string_view>
#include <utility>
#include <vector>

namespace scpp::detail {
bool db_slot::accepts(char c) const {
    return (c == 'i' && (type == kind::integer || type == kind::boxed)) ||
           (c == 'd' && (type == kind::real || type == kind::boxed)) ||
           ((c == 's' || c == 'b') && (type == kind::bytes || type == kind::boxed));
}
dynamic db_slot::read() const {
    switch (type) {
    case kind::integer:
        return dynamic::from_integer(*static_cast<const int64 *>(address));
    case kind::real:
        return dynamic::from_floating(*static_cast<const float64 *>(address));
    case kind::bytes:
        return dynamic::from_string(*static_cast<const string *>(address));
    case kind::boxed: {
        const auto &v = *static_cast<const mixed *>(address);
        switch (v.kind()) {
        case boxed_kind::integer:
            return dynamic::from_integer(v.get_integer());
        case boxed_kind::floating:
            return dynamic::from_floating(v.get_floating());
        case boxed_kind::string:
            return dynamic::from_string(v.get_string());
        case boxed_kind::null:
            return {};
        default:
            return dynamic::from_boolean(false);
        }
    }
    }
    return {};
}
struct db_status {
    int64 number{};
    string message;
    int64 affected{}, inserted{};
    void fail(int64 n, const char *m) {
        number = n;
        message = string{m};
        affected = 0;
        inserted = 0;
    }
};
struct mysqli_stmt_state;
struct mysqli_state {
    std::atomic<size_t> references{1};
    MYSQL *native{};
    bool status_reported{};
    mysqli_cursor_state *cursor{}; // Non-owning; the active cursor keeps its connection alive.
    db_status status, connection;
    std::set<mysqli_stmt_state *> statements;
    ~mysqli_state() {
        if (native)
            mysql_close(native);
    }
};
struct mysqli_result_state {
    std::atomic<size_t> references{1};
    std::vector<string> names;
    std::vector<std::vector<dynamic>> rows;
    size_t cursor{};
};
struct mysqli_stmt_state {
    std::atomic<size_t> references{1};
    mysqli owner;
    MYSQL_STMT *native{};
    db_status status;
    string binding_types;
    std::vector<struct db_slot> slots;
    bool result_available{};
    ~mysqli_stmt_state();
};

struct bound_result {
    struct column {
        char bytes[128]{};
        double real{};
        unsigned long length{};
        my_bool null{};
        enum_field_types type{};
    };
    std::vector<column> columns;
    std::vector<MYSQL_BIND> bindings;
    bool bind(MYSQL_STMT *stmt, MYSQL_RES *metadata);
    template<class Append> bool decode(MYSQL_STMT *stmt, Append append);
};
struct mysqli_cursor_state {
    std::atomic<size_t> references{1};
    mysqli_stmt owner;
    mysqli direct_owner;
    std::unique_ptr<MYSQL_RES, decltype(&mysql_free_result)> direct_result{nullptr, mysql_free_result};
    MYSQL_ROW current_row{};
    bound_result reader;
    std::unique_ptr<output_slots> slots;
    db_status status;
    bool active{};
    void record_error() {
        auto &s = *mysqli_stmt_access::get(owner);
        auto *db = mysqli_access::get(s.owner)->native;
        if (mysql_stmt_errno(s.native))
            status.fail(mysql_stmt_errno(s.native), mysql_stmt_error(s.native));
        else if (mysql_errno(db))
            status.fail(mysql_errno(db), mysql_error(db));
        else
            status.fail(CR_UNKNOWN_ERROR, "Connector/C failed to read statement result");
    }
    void invalidate() {
        status.fail(CR_STMT_CLOSED, direct_result ? "connection closed during streaming" : "statement closed during streaming");
        release();
    }
    bool release();
    ~mysqli_cursor_state() { release(); }
};

bool mysqli_cursor_state::release() {
    if (!std::exchange(active, false))
        return !status.number;
    if (auto *db = mysqli_access::get(direct_owner)) {
        auto *n = db->native;
        current_row = nullptr;
        slots->positioned = false;
        // Discard any remaining rows and any additional sets (e.g. CALL) on this connection.
        for (;;) {
            if (direct_result) {
                direct_result.reset();
                if (mysql_errno(n) && !status.number) status.fail(mysql_errno(n), mysql_error(n));
            }
            if (!mysql_more_results(n)) break;
            const int rc = mysql_next_result(n);
            if (rc != 0) {
                if (rc > 0 && !status.number) status.fail(mysql_errno(n), mysql_error(n));
                break;
            }
            if (mysql_field_count(n)) {
                direct_result.reset(mysql_use_result(n));
                if (!direct_result) {
                    if (!status.number) status.fail(mysql_errno(n), mysql_error(n));
                    break;
                }
            }
        }
        db->cursor = nullptr;
        db->status = status;
        db->status_reported = !status.number;
        return !status.number;
    }
    auto &s = *mysqli_stmt_access::get(owner);
    auto &db = *mysqli_access::get(s.owner);
    db.cursor = nullptr;
    if (slots) slots->positioned = false;
    auto *n = s.native;
    // Also discard subsequent result sets from a stored procedure on this statement.
    for (;;) {
        if (mysql_stmt_field_count(n) && mysql_stmt_free_result(n)) {
            if (!status.number) record_error();
            break;
        }
        if (!mysql_stmt_more_results(n))
            break;
        int rc = mysql_stmt_next_result(n);
        if (rc != 0) {
            if (rc > 0 && !status.number) record_error();
            break;
        }
    }
    db.status_reported = !status.number;
    if (status.number) s.status = status;
    return !status.number;
}

mysqli_stmt_state::~mysqli_stmt_state() {
    if (native)
        mysql_stmt_close(native);
    if (auto *s = mysqli_access::get(owner))
        s->statements.erase(this);
}
} // namespace scpp::detail
namespace scpp::mysqli_api {
using namespace detail;
static MYSQL *connection(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    if (s && s->cursor) {
        s->status.fail(CR_COMMANDS_OUT_OF_SYNC, "connection has an active streaming cursor");
        return nullptr;
    }
    if (s && !s->native)
        s->status.fail(1, "closed connection");
    return s ? s->native : nullptr;
}
static MYSQL_STMT *statement(const mysqli_stmt &h) {
    auto *s = mysqli_stmt_access::get(h);
    if (s && s->native && mysqli_access::get(s->owner)->cursor) {
        s->status.fail(CR_COMMANDS_OUT_OF_SYNC, "connection has an active streaming cursor");
        return nullptr;
    }
    if (s && !s->native)
        s->status.fail(1, "closed statement");
    return s ? s->native : nullptr;
}
static std::string bytes(const string &s) {
    return {s.data(), static_cast<size_t>(s.size())};
}
static dynamic cell(enum_field_types type, const char *data, unsigned long len) {
    if (!data)
        return {};
    if (type == MYSQL_TYPE_BIT && len == 1)
        return dynamic::from_integer(static_cast<int64>(static_cast<unsigned char>(*data)));
    switch (type) {
    case MYSQL_TYPE_TINY:
    case MYSQL_TYPE_SHORT:
    case MYSQL_TYPE_LONG:
    case MYSQL_TYPE_INT24:
    case MYSQL_TYPE_YEAR:
    case MYSQL_TYPE_LONGLONG: {
        int64 i{};
        auto [end, ec] = std::from_chars(data, data + len, i);
        if (ec == std::errc{} && end == data + len)
            return dynamic::from_integer(i);
        break;
    }
    case MYSQL_TYPE_FLOAT:
    case MYSQL_TYPE_DOUBLE:
    case MYSQL_TYPE_DECIMAL:
    case MYSQL_TYPE_NEWDECIMAL: {
        std::string text(data, len);
        char *end{};
        errno = 0;
        double v = std::strtod(text.c_str(), &end);
        if (!errno && end == text.data() + len)
            return dynamic::from_floating(v);
        break;
    }
    default:
        break;
    }
    return dynamic::from_string(string{data, static_cast<int64>(len)});
}
} // namespace scpp::mysqli_api
namespace scpp::detail {
bool bound_result::bind(MYSQL_STMT *stmt, MYSQL_RES *metadata) {
    auto count = mysql_num_fields(metadata);
    auto *fields = mysql_fetch_fields(metadata);
    columns.resize(count);
    bindings.resize(count);
    for (unsigned i = 0; i < count; ++i) {
        auto &field = columns[i];
        auto &b = bindings[i];
        field.type = fields[i].type;
        b.buffer_type = MYSQL_TYPE_STRING;
        b.buffer = field.bytes;
        b.buffer_length = sizeof(field.bytes);
        if (field.type == MYSQL_TYPE_FLOAT || field.type == MYSQL_TYPE_DOUBLE) {
            b.buffer_type = MYSQL_TYPE_DOUBLE;
            b.buffer = &field.real;
            b.buffer_length = sizeof(field.real);
        }
        b.length = &field.length;
        b.is_null = &field.null;
    }
    return mysql_stmt_bind_result(stmt, bindings.data()) == 0;
}

template<class Append> bool bound_result::decode(MYSQL_STMT *stmt, Append append) {
    for (unsigned i = 0; i < columns.size(); ++i) {
        auto &f = columns[i];
        if (f.null) append(dynamic{});
        else if (bindings[i].buffer_type == MYSQL_TYPE_DOUBLE) append(dynamic::from_floating(f.real));
        else if (f.length <= sizeof(f.bytes)) append(mysqli_api::cell(f.type, f.bytes, f.length));
        else {
            std::string full(f.length, '\0');
            auto b = bindings[i];
            b.buffer = full.data();
            b.buffer_length = full.size();
            if (mysql_stmt_fetch_column(stmt, &b, i, 0)) return false;
            append(mysqli_api::cell(f.type, full.data(), f.length));
        }
    }
    return true;
}
} // namespace scpp::detail
namespace scpp::mysqli_api {
mysqli php_connect(const string &host, const string &user, const string &password, const string &db,
                   int64 port, const string &socket) {
    auto *s = new mysqli_state;
    auto handle = mysqli_access::adopt(s);
    auto h = bytes(host), u = bytes(user), p = bytes(password), d = bytes(db), sock = bytes(socket);
    bool valid = port >= 0 && port <= 65535;
    for (auto *a : {&h, &u, &p, &d, &sock})
        if (a->find('\0') != a->npos)
            valid = false;
    if (!valid)
        s->connection.fail(1, "invalid connection arguments");
    else if (!(s->native = mysql_init(nullptr)))
        s->connection.fail(1, "connector initialization failed");
    else if (!mysql_real_connect(s->native, h.c_str(), u.c_str(), p.c_str(), d.empty() ? nullptr : d.c_str(),
                                 static_cast<unsigned>(port), sock.empty() ? nullptr : sock.c_str(), 0)) {
        s->connection.fail(mysql_errno(s->native), mysql_error(s->native));
        mysql_close(std::exchange(s->native, nullptr));
    }
    s->status_reported = s->native != nullptr;
    s->status = s->connection;
    return handle;
}
result_mysqli connect(const string &h, const string &u, const string &p, const string &d, int64 port,
                      const string &sock) {
    auto v = php_connect(h, u, p, d, port, sock);
    auto *s = mysqli_access::get(v);
    if (!s->native)
        return result_mysqli{exception{s->connection.message}};
    return result_mysqli{std::move(v)};
}
static bool update(mysqli_state &s, int rc) {
    s.status_reported = rc == 0;
    if (rc) {
        s.status.fail(mysql_errno(s.native), mysql_error(s.native));
        return false;
    }
    s.status = {};
    s.status.inserted = static_cast<int64>(mysql_insert_id(s.native));
    s.status.affected = static_cast<int64>(mysql_affected_rows(s.native));
    return true;
}
result_or_bool_mysqli_result query(const mysqli &h, const string &sql) {
    auto *n = connection(h);
    if (!n)
        return {};
    auto &s = *mysqli_access::get(h);
    if (!update(s, mysql_real_query(n, sql.data(), sql.size())))
        return {};
    if (!mysql_field_count(n))
        return result_or_bool_mysqli_result::from_true();
    std::unique_ptr<MYSQL_RES, decltype(&mysql_free_result)> res(mysql_store_result(n), mysql_free_result);
    if (!res) {
        update(s, 1);
        return {};
    }
    auto *out = new mysqli_result_state;
    auto handle = mysqli_result_access::adopt(out);
    auto count = mysql_num_fields(res.get());
    auto *fields = mysql_fetch_fields(res.get());
    for (unsigned i = 0; i < count; ++i)
        out->names.emplace_back(fields[i].name, fields[i].name_length);
    while (auto row = mysql_fetch_row(res.get())) {
        auto *lengths = mysql_fetch_lengths(res.get());
        auto &values = out->rows.emplace_back();
        for (unsigned i = 0; i < count; ++i)
            values.push_back(cell(fields[i].type, row[i], lengths[i]));
    }
    if (mysql_errno(n)) {
        update(s, 1);
        return {};
    }
    s.status.affected = out->rows.size();
    return result_or_bool_mysqli_result{std::move(handle)};
}
result_or_false_mysqli_stmt prepare(const mysqli &h, const string &sql) {
    auto *n = connection(h);
    if (!n)
        return {};
    auto &c = *mysqli_access::get(h);
    auto *s = new mysqli_stmt_state;
    auto handle = mysqli_stmt_access::adopt(s);
    s->owner = h;
    s->native = mysql_stmt_init(n);
    if (!s->native) {
        update(c, 1);
        return {};
    }
    if (mysql_stmt_prepare(s->native, sql.data(), sql.size())) {
        c.status_reported = false;
        c.status.fail(mysql_stmt_errno(s->native), mysql_stmt_error(s->native));
        return {};
    }
    c.statements.insert(s);
    c.status = {};
    return result_or_false_mysqli_stmt{std::move(handle)};
}
void stmt_close(const mysqli_stmt &h) {
    auto *s = mysqli_stmt_access::get(h);
    if (!s)
        return;
    auto *cursor = mysqli_access::get(s->owner)->cursor;
    if (cursor && mysqli_stmt_access::get(cursor->owner) == s) cursor->invalidate();
    if (s->native)
        mysql_stmt_close(std::exchange(s->native, nullptr));
    s->slots.clear();
    if (auto *c = mysqli_access::get(s->owner))
        c->statements.erase(s);
}
void close(const mysqli &h) {
    auto *c = mysqli_access::get(h);
    if (!c || !c->native)
        return;
    if (c->cursor) c->cursor->invalidate();
    for (auto *s : c->statements) {
        mysql_stmt_close(std::exchange(s->native, nullptr));
        s->slots.clear();
    }
    c->statements.clear();
    mysql_close(std::exchange(c->native, nullptr));
}
bool_t set_charset(const mysqli &h, const string &charset) {
    auto *n = connection(h);
    if (!n)
        return false;
    auto &s = *mysqli_access::get(h);
    auto name = bytes(charset);
    if (name.find('\0') != name.npos) {
        s.status.fail(1, "invalid charset");
        return false;
    }
    return update(s, mysql_set_character_set(n, name.c_str()));
}
mysqli_transaction_state transaction_status(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    if (!s || !s->native || !s->status_reported || s->native->status != MYSQL_STATUS_READY)
        return {};
    unsigned int flags{};
    if (mariadb_get_infov(s->native, MARIADB_CONNECTION_SERVER_STATUS, &flags) ||
        (flags & SERVER_MORE_RESULTS_EXIST))
        return {};
    return {.autocommit = (flags & SERVER_STATUS_AUTOCOMMIT) != 0,
            .available = true,
            .in_transaction = (flags & SERVER_STATUS_IN_TRANS) != 0};
}
bool_t begin_transaction(const mysqli &h) {
    auto *n = connection(h);
    return n && update(*mysqli_access::get(h), mysql_query(n, "START TRANSACTION"));
}
bool_t commit(const mysqli &h) {
    auto *n = connection(h);
    return n && update(*mysqli_access::get(h), mysql_commit(n));
}
bool_t rollback(const mysqli &h) {
    auto *n = connection(h);
    return n && update(*mysqli_access::get(h), mysql_rollback(n));
}
static dynamic fetch(const mysqli_result &h, bool assoc) {
    auto *s = mysqli_result_access::get(h);
    if (!s || s->cursor >= s->rows.size())
        return {};
    const auto &cells = s->rows[s->cursor++];
    auto row = dynamic::container();
    for (size_t i = 0; i < cells.size(); ++i) {
        if (assoc)
            row.set(s->names[i], cells[i]);
        else
            row.append(cells[i]);
    }
    return row;
}
dynamic fetch_row(const mysqli_result &h) {
    return fetch(h, false);
}
dynamic fetch_assoc(const mysqli_result &h) {
    return fetch(h, true);
}
static bool stmt_fail(mysqli_stmt_state &s) {
    mysqli_access::get(s.owner)->status_reported = false;
    s.status.fail(mysql_stmt_errno(s.native), mysql_stmt_error(s.native));
    return false;
}
struct param {
    long long integer{};
    double real{};
    string data;
};
static bool executed(mysqli_stmt_state &s) {
    s.status = {};
    s.status.inserted = static_cast<int64>(mysql_stmt_insert_id(s.native));
    s.status.affected = static_cast<int64>(mysql_stmt_affected_rows(s.native));
    s.result_available = mysql_stmt_field_count(s.native) != 0;
    auto *c = mysqli_access::get(s.owner);
    c->status_reported = !s.result_available;
    c->status = s.status;
    return true;
}
static bool execute(mysqli_stmt_state &s, const string &types, const std::vector<dynamic> &values) {
    s.result_available = false;
    mysql_stmt_free_result(s.native);
    if (values.size() != mysql_stmt_param_count(s.native) ||
        static_cast<size_t>(types.size()) != values.size()) {
        s.status.fail(1, "bound argument count mismatch");
        return false;
    }
    std::vector<MYSQL_BIND> bindings(values.size());
    std::vector<param> storage(values.size());
    for (size_t i = 0; i < values.size(); ++i) {
        auto &b = bindings[i];
        auto &v = values[i];
        auto &p = storage[i];
        char type = types.data()[i];
        if (std::string_view("idsb").find(type) == std::string_view::npos) {
            s.status.fail(1, "invalid binding type");
            return false;
        }
        if (v.kind() == boxed_kind::null)
            b.buffer_type = MYSQL_TYPE_NULL;
        else if (type == 'i' && v.kind() == boxed_kind::integer) {
            p.integer = v.get_integer();
            b.buffer_type = MYSQL_TYPE_LONGLONG;
            b.buffer = &p.integer;
        } else if (type == 'd' && v.kind() == boxed_kind::floating) {
            p.real = v.get_floating();
            b.buffer_type = MYSQL_TYPE_DOUBLE;
            b.buffer = &p.real;
        } else if ((type == 's' || type == 'b') && v.kind() == boxed_kind::string) {
            p.data = v.get_string();
            b.buffer_type = type == 'b' ? MYSQL_TYPE_BLOB : MYSQL_TYPE_STRING;
            b.buffer = const_cast<char *>(p.data.data());
            b.buffer_length = p.data.size();
        } else {
            s.status.fail(1, "bound argument type mismatch");
            return false;
        }
    }
    if ((!bindings.empty() && mysql_stmt_bind_param(s.native, bindings.data())) ||
        mysql_stmt_execute(s.native))
        return stmt_fail(s);
    return executed(s);
}
static bool discard_statement_result(mysqli_stmt_state &s) {
    s.result_available = false;
    // Connector/C 3.4 reports CR_STMT_NO_RESULT when there is nothing to discard.
    // The 3.3 headers omit its name, even when the binary loads a newer client.
    constexpr unsigned int no_statement_result = 5025;
    return !mysql_stmt_free_result(s.native) || mysql_stmt_errno(s.native) == no_statement_result || stmt_fail(s);
}
static bool execute_typed_batch(const mysqli_stmt &h, const mysqli_batch &batch, int64 row, bool bulk) {
    auto *n = statement(h);
    if (!n)
        return false;
    auto &s = *mysqli_stmt_access::get(h);
    auto *data = mysqli_batch_access::get(batch);
    if (!data || data->columns.empty() || data->columns.size() != mysql_stmt_param_count(n)) {
        s.status.fail(1, "batch column count must match statement parameters");
        return false;
    }
    const auto count = static_cast<unsigned int>(data->columns.front().indicators.size());
    if (row < 0 || static_cast<uint64_t>(row) >= count) {
        s.status.fail(1, "batch row out of range");
        return false;
    }
    std::vector<MYSQL_BIND> bindings;
    bindings.reserve(data->columns.size());
    for (auto &column : data->columns)
        bindings.push_back(column.binding(row, bulk));
    if (!discard_statement_result(s)) return false;
    if (bulk && mysql_stmt_attr_set(n, STMT_ATTR_ARRAY_SIZE, &count))
        return stmt_fail(s);
    const bool success = !mysql_stmt_bind_param(n, bindings.data()) && !mysql_stmt_execute(n);
    if (!success)
        stmt_fail(s);
    // Ordinary execute and bind_param share this statement after bulk execution.
    const unsigned int scalar_mode = 0;
    if (bulk && mysql_stmt_attr_set(n, STMT_ATTR_ARRAY_SIZE, &scalar_mode))
        return stmt_fail(s);
    return success && executed(s);
}
bool_t execute_id_slice_binds(const mysqli_stmt &h, const vector_int64 &ids, int64 offset, int64 count,
                              const string &types, const scalar_bind *tail, size_t tail_count) {
    auto *n = statement(h);
    if (!n) return false;
    auto &s = *mysqli_stmt_access::get(h);
    if (!discard_statement_result(s)) return false;

    const auto size = ids.size();
    if (offset < 0 || count < 0 || offset > size || count > size - offset) {
        s.status.fail(1, "ID slice out of range");
        return false;
    }
    const auto total = mysql_stmt_param_count(n);
    if (static_cast<size_t>(types.size()) != tail_count || tail_count > total ||
        static_cast<size_t>(count) != total - tail_count) {
        s.status.fail(1, "bound argument count mismatch");
        return false;
    }
    std::vector<MYSQL_BIND> bindings(total);
    const auto *data = vector_cursor_access::position_data<int64>(ids);
    for (int64 i = 0; i < count; ++i) {
        bindings[i].buffer_type = MYSQL_TYPE_LONGLONG;
        bindings[i].buffer = const_cast<int64 *>(data + offset + i);
    }
    for (size_t i = 0; i < tail_count; ++i) {
        auto &b = bindings[count + i];
        const auto &v = tail[i];
        const char code = types.data()[i];
        if (std::string_view("idsb").find(code) == std::string_view::npos) {
            s.status.fail(1, "invalid binding type");
            return false;
        }
        if (v.type == scalar_bind::kind::null_value) b.buffer_type = MYSQL_TYPE_NULL;
        else if (code == 'i' && v.type == scalar_bind::kind::integer) {
            b.buffer_type = MYSQL_TYPE_LONGLONG;
            b.buffer = const_cast<int64 *>(&v.integer);
        } else if (code == 'd' && v.type == scalar_bind::kind::real) {
            b.buffer_type = MYSQL_TYPE_DOUBLE;
            b.buffer = const_cast<double *>(&v.real);
        } else if ((code == 's' || code == 'b') && v.type == scalar_bind::kind::text) {
            b.buffer_type = code == 'b' ? MYSQL_TYPE_BLOB : MYSQL_TYPE_STRING;
            b.buffer = const_cast<char *>(v.text->data());
            b.buffer_length = v.text->size();
        } else {
            s.status.fail(1, "bound argument type mismatch");
            return false;
        }
    }
    if ((total && mysql_stmt_bind_param(n, bindings.data())) || mysql_stmt_execute(n)) return stmt_fail(s);
    return executed(s);
}
bool_t execute_batch(const mysqli_stmt &h, const mysqli_batch &batch) {
    return execute_typed_batch(h, batch, 0, true);
}
bool_t execute_batch_row(const mysqli_stmt &h, const mysqli_batch &batch, int64 row) {
    return execute_typed_batch(h, batch, row, false);
}
bool_t execute_values(const mysqli_stmt &h, const string &types, const dynamic &input) {
    if (!statement(h))
        return false;
    auto &s = *mysqli_stmt_access::get(h);
    if (input.kind() != boxed_kind::container || !input.is_packed_container()) {
        s.status.fail(1, "expected packed argument list");
        return false;
    }
    std::vector<dynamic> values;
    for (int64 i = 0; i < input.container_size(); ++i)
        values.push_back(input.read(i));
    return execute(s, types, values);
}
bool_t bind_slots(const mysqli_stmt &h, const string &types, const db_slot *slots, size_t count) {
    if (!statement(h))
        return false;
    auto &s = *mysqli_stmt_access::get(h);
    if (static_cast<size_t>(types.size()) != count || mysql_stmt_param_count(s.native) != count) {
        s.status.fail(1, "invalid binding count");
        return false;
    }
    for (size_t i = 0; i < count; ++i)
        if (!slots[i].accepts(types.data()[i])) {
            s.status.fail(1, "invalid binding type");
            return false;
        }
    s.slots.assign(slots, slots + count);
    s.binding_types = types;
    s.status = {};
    return true;
}
bool_t stmt_execute(const mysqli_stmt &h) {
    if (!statement(h))
        return false;
    auto &s = *mysqli_stmt_access::get(h);
    std::vector<dynamic> values;
    for (const auto &slot : s.slots)
        values.push_back(slot.read());
    return execute(s, s.binding_types, values);
}
mysqli_layout layout_create(const string &codes) {
    auto *layout = new mysqli_layout_state;
    auto handle = mysqli_layout_access::adopt(layout);
    for (char code : std::string_view(codes.data(), codes.size())) {
        switch (code) {
        case 'i': layout->types.push_back(MYSQL_TYPE_LONGLONG); break;
        case 'd': layout->types.push_back(MYSQL_TYPE_DOUBLE); break;
        case 's': layout->types.push_back(MYSQL_TYPE_STRING); break;
        default: throw std::invalid_argument("invalid typed cursor layout code");
        }
    }
    if (layout->types.empty()) throw std::invalid_argument("empty typed cursor layout");
    return handle;
}

static result_or_false_mysqli_cursor open_result_cursor(const mysqli_stmt &h, const mysqli_layout_state *layout) {
    auto *n = statement(h);
    if (!n) return {};
    auto &s = *mysqli_stmt_access::get(h);
    if (!s.result_available) {
        if (!s.status.number) s.status.fail(1, "statement has no pending result");
        return {};
    }
    auto *c = new mysqli_cursor_state;
    auto cursor = mysqli_cursor_access::adopt(c);
    c->owner = h;
    c->active = true;
    mysqli_access::get(s.owner)->cursor = c;
    s.result_available = false;
    if (layout && layout->types.size() != mysql_stmt_field_count(n)) {
        c->status.fail(CR_UNSUPPORTED_PARAM_TYPE, "typed cursor layout must match projection width");
        return {};
    }
    if (layout) {
        c->slots = std::make_unique<output_slots>(*layout);
        if (!c->slots->bind(n)) {
            c->record_error();
            return {};
        }
    } else {
        std::unique_ptr<MYSQL_RES, decltype(&mysql_free_result)> meta(mysql_stmt_result_metadata(n), mysql_free_result);
        if (!meta || !c->reader.bind(n, meta.get())) {
            c->record_error();
            return {};
        }
    }
    return result_or_false_mysqli_cursor{std::move(cursor)};
}

result_or_false_mysqli_cursor stmt_open_cursor(const mysqli_stmt &h) {
    return open_result_cursor(h, nullptr);
}
result_or_false_mysqli_cursor stmt_open_typed_cursor(const mysqli_stmt &h, const mysqli_layout &layout) {
    auto *l = mysqli_layout_access::get(layout);
    if (!l) throw std::invalid_argument("missing typed cursor layout");
    return open_result_cursor(h, l);
}

result_or_false_mysqli_cursor open_typed_cursor(const mysqli &h, const string &sql, const mysqli_layout &layout) {
    auto *n = connection(h);
    if (!n) return {};
    auto *l = mysqli_layout_access::get(layout);
    if (!l) throw std::invalid_argument("missing typed cursor layout");
    auto *c = new mysqli_cursor_state;
    auto cursor = mysqli_cursor_access::adopt(c);
    c->direct_owner = h;
    c->slots = std::make_unique<output_slots>(*l);
    auto &db = *mysqli_access::get(h);
    if (!update(db, mysql_real_query(n, sql.data(), sql.size()))) return {};
    c->active = true;
    db.cursor = c;
    db.status_reported = false;
    if (!mysql_field_count(n)) {
        c->status.fail(CR_UNSUPPORTED_PARAM_TYPE, "typed cursor requires a result set");
        return {};
    }
    c->direct_result.reset(mysql_use_result(n));
    if (!c->direct_result) {
        c->status.fail(mysql_errno(n), mysql_error(n));
        return {};
    }
    if (mysql_num_fields(c->direct_result.get()) != l->types.size()) {
        c->status.fail(CR_UNSUPPORTED_PARAM_TYPE, "typed cursor layout must match projection width");
        return {};
    }
    return result_or_false_mysqli_cursor{std::move(cursor)};
}

static bool direct_integer(const char *data, unsigned long len, enum_field_types source, int64 &out) {
    if (source == MYSQL_TYPE_BIT) {
        if (len > 8 || (len == 8 && (static_cast<unsigned char>(*data) & 0x80))) return false;
        out = 0;
        for (unsigned long j = 0; j < len; ++j) out = (out << 8) | static_cast<unsigned char>(data[j]);
        return true;
    }
    auto [end, ec] = std::from_chars(data, data + len, out);
    return ec == std::errc{} && end == data + len;
}

static bool direct_float(const char *data, unsigned long len, double &out) {
    // Connector/C terminates every text-protocol cell; verify the authoritative byte length as well.
    struct numeric_locale {
        locale_t value = newlocale(LC_NUMERIC_MASK, "C", nullptr);
        numeric_locale() { if (!value) throw std::runtime_error("cannot create numeric locale"); }
        ~numeric_locale() { freelocale(value); }
    };
    static const numeric_locale numeric;
    char *end{};
    errno = 0;
    out = strtod_l(data, &end, numeric.value);
    return len && end == data + len && !errno && std::isfinite(out);
}

static int64 advance_direct(mysqli_cursor_state &c) {
    auto *res = c.direct_result.get();
    auto *n = mysqli_access::get(c.direct_owner)->native;
    c.current_row = mysql_fetch_row(res);
    if (!c.current_row) {
        if (mysql_errno(n)) c.status.fail(mysql_errno(n), mysql_error(n));
        return c.release() ? 0 : -1;
    }
    const auto *lengths = mysql_fetch_lengths(res);
    const auto *fields = mysql_fetch_fields(res);
    for (size_t i = 0; i < c.slots->values.size(); ++i) {
        auto &v = c.slots->values[i];
        const char *data = c.current_row[i];
        v.length = lengths[i];
        v.null = data == nullptr;
        if (v.null) continue;
        if ((v.type == MYSQL_TYPE_LONGLONG && !direct_integer(data, v.length, fields[i].type, v.integer))
            || (v.type == MYSQL_TYPE_DOUBLE && !direct_float(data, v.length, v.real))) {
            c.status.fail(1264, "value out of range for typed cursor slot");
            c.release();
            return -1;
        }
    }
    c.slots->positioned = true;
    return 1;
}

static int64 advance(const mysqli_cursor &h, dynamic *row) {
    auto *c = mysqli_cursor_access::get(h);
    if (!c) return -1;
    if (!c->active) return c->status.number ? -1 : 0;
    if (bool(c->slots) == bool(row)) throw std::logic_error("wrong cursor advance operation");
    if (c->slots) c->slots->positioned = false;
    if (c->direct_result) return advance_direct(*c);
    auto *n = mysqli_stmt_access::get(c->owner)->native;
    const int rc = mysql_stmt_fetch(n);
    if (rc == MYSQL_NO_DATA) return c->release() ? 0 : -1;
    if (rc == 0 || rc == MYSQL_DATA_TRUNCATED) {
        if (c->slots) {
            if (c->slots->finish(n, c->status)) return 1;
        } else {
            auto next = dynamic::container();
            if (c->reader.decode(n, [&](const dynamic &v) { next.append(v); })) {
                *row = std::move(next);
                return 1;
            }
        }
    }
    if (!c->status.number) c->record_error();
    c->release();
    return -1;
}
int64 cursor_next(const mysqli_cursor &h, dynamic &row) { return advance(h, &row); }
int64 cursor_advance(const mysqli_cursor &h) { return advance(h, nullptr); }

static const output_slots &slots(const mysqli_cursor &h) {
    auto *c = mysqli_cursor_access::get(h);
    if (!c || !c->slots) throw std::logic_error("expected typed cursor");
    return *c->slots;
}
bool_t cursor_is_null(const mysqli_cursor &h, int64 i) { return slots(h).at(i).null; }
int64 cursor_get_int(const mysqli_cursor &h, int64 i) {
    return slots(h).at(i, MYSQL_TYPE_LONGLONG).integer;
}
float64 cursor_get_float(const mysqli_cursor &h, int64 i) {
    return slots(h).at(i, MYSQL_TYPE_DOUBLE).real;
}
string cursor_get_string(const mysqli_cursor &h, int64 i) {
    auto &v = slots(h).at(i, MYSQL_TYPE_STRING);
    if (auto row = mysqli_cursor_access::get(h)->current_row) return string{row[i], static_cast<int64>(v.length)};
    return string{v.length > sizeof(v.bytes) ? v.overflow.data() : v.bytes, static_cast<int64>(v.length)};
}
bool_t cursor_close(const mysqli_cursor &h) {
    auto *c = mysqli_cursor_access::get(h);
    return c && c->release();
}
string cursor_error(const mysqli_cursor &h) {
    auto *c = mysqli_cursor_access::get(h);
    return c ? c->status.message : string{"empty cursor"};
}
int64 cursor_errno(const mysqli_cursor &h) {
    auto *c = mysqli_cursor_access::get(h);
    return c ? c->status.number : 1;
}

result_or_false_mysqli_result stmt_get_result(const mysqli_stmt &h) {
    auto *n = statement(h);
    if (!n)
        return {};
    auto &s = *mysqli_stmt_access::get(h);
    if (!std::exchange(s.result_available, false)) {
        s.status.fail(1, "statement has no pending result");
        return {};
    }
    std::unique_ptr<MYSQL_RES, decltype(&mysql_free_result)> meta(mysql_stmt_result_metadata(n),
                                                                  mysql_free_result);
    if (!meta || mysql_stmt_store_result(n)) {
        stmt_fail(s);
        return {};
    }
    auto *out = new mysqli_result_state;
    auto handle = mysqli_result_access::adopt(out);
    auto *fields = mysql_fetch_fields(meta.get());
    for (unsigned i = 0; i < mysql_num_fields(meta.get()); ++i)
        out->names.emplace_back(fields[i].name, fields[i].name_length);
    bound_result reader;
    if (!reader.bind(n, meta.get())) {
        stmt_fail(s);
        return {};
    }
    int rc;
    while ((rc = mysql_stmt_fetch(n)) == 0 || rc == MYSQL_DATA_TRUNCATED) {
        auto &row = out->rows.emplace_back();
        row.reserve(reader.columns.size());
        if (!reader.decode(n, [&](dynamic value) { row.push_back(std::move(value)); })) {
            stmt_fail(s);
            return {};
        }
    }
    if (rc != MYSQL_NO_DATA) {
        stmt_fail(s);
        return {};
    }
    mysql_stmt_free_result(n);
    mysqli_access::get(s.owner)->status_reported = true;
    s.status = {};
    return result_or_false_mysqli_result{std::move(handle)};
}
result_mysqli connect() {
    return connect(string{"127.0.0.1"}, string{}, string{}, string{}, 3306, string{});
}
result_mysqli connect(const string &host) {
    return connect(host, string{}, string{}, string{}, 3306, string{});
}
result_mysqli connect(const string &host, const string &user) {
    return connect(host, user, string{}, string{}, 3306, string{});
}
result_mysqli connect(const string &host, const string &user, const string &password) {
    return connect(host, user, password, string{}, 3306, string{});
}
result_mysqli connect(const string &host, const string &user, const string &password, const string &db) {
    return connect(host, user, password, db, 3306, string{});
}
result_mysqli connect(const string &host, const string &user, const string &password, const string &db,
                      int64 port) {
    return connect(host, user, password, db, port, string{});
}
mysqli php_connect() {
    return php_connect(string{"127.0.0.1"}, string{}, string{}, string{}, 3306, string{});
}
mysqli php_connect(const string &host) {
    return php_connect(host, string{}, string{}, string{}, 3306, string{});
}
mysqli php_connect(const string &host, const string &user) {
    return php_connect(host, user, string{}, string{}, 3306, string{});
}
mysqli php_connect(const string &host, const string &user, const string &password) {
    return php_connect(host, user, password, string{}, 3306, string{});
}
mysqli php_connect(const string &host, const string &user, const string &password, const string &db) {
    return php_connect(host, user, password, db, 3306, string{});
}
mysqli php_connect(const string &host, const string &user, const string &password, const string &db,
                   int64 port) {
    return php_connect(host, user, password, db, port, string{});
}
int64 connect_errno(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    return s ? s->connection.number : int64{};
}
string connect_error(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    return s ? s->connection.message : string{};
}
string error(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    return s ? s->status.message : string{};
}
int64 errno_code(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    return s ? s->status.number : int64{};
}
int64 insert_id(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    return s ? s->status.inserted : int64{};
}
int64 affected_rows(const mysqli &h) {
    auto *s = mysqli_access::get(h);
    return s ? s->status.affected : int64{};
}
string stmt_error(const mysqli_stmt &h) {
    auto *s = mysqli_stmt_access::get(h);
    return s ? s->status.message : string{};
}
int64 stmt_errno_code(const mysqli_stmt &h) {
    auto *s = mysqli_stmt_access::get(h);
    return s ? s->status.number : int64{};
}
int64 stmt_insert_id(const mysqli_stmt &h) {
    auto *s = mysqli_stmt_access::get(h);
    return s ? s->status.inserted : int64{};
}
int64 stmt_affected_rows(const mysqli_stmt &h) {
    auto *s = mysqli_stmt_access::get(h);
    return s ? s->status.affected : int64{};
}
int64 result_num_rows(const mysqli_result &h) {
    auto *s = mysqli_result_access::get(h);
    return s ? static_cast<int64>(s->rows.size()) : 0;
}
} // namespace scpp::mysqli_api
#include "mysqli_values.hpp"
