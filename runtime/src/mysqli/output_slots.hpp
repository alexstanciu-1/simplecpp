#pragma once
#include "mysqli_provider.hpp"
#include <mysql.h>
#include <atomic>
#include <cstddef>
#include <stdexcept>
#include <vector>

namespace scpp::detail {
struct mysqli_layout_state {
    std::atomic<size_t> references{1};
    std::vector<enum_field_types> types;
};

// Addresses in these arrays stay fixed from bind_result through cursor release.
struct output_slots {
    struct slot {
        enum_field_types type{};
        int64 integer{};
        double real{};
        char bytes[128]{};
        std::vector<char> overflow;
        unsigned long length{};
        my_bool null{}, error{};
    };
    std::vector<slot> values;
    std::vector<MYSQL_BIND> bindings;
    bool positioned{};

    explicit output_slots(const mysqli_layout_state &layout) {
        values.resize(layout.types.size());
        for (size_t i = 0; i < values.size(); ++i) values[i].type = layout.types[i];
    }

    bool bind(MYSQL_STMT *stmt) {
        bindings.resize(values.size());
        for (size_t i = 0; i < values.size(); ++i) {
            auto &v = values[i];
            auto &b = bindings[i];
            b.buffer_type = v.type;
            b.is_null = &v.null;
            b.error = &v.error;
            b.length = &v.length;
            switch (b.buffer_type) {
            case MYSQL_TYPE_LONGLONG:
                b.buffer = &v.integer;
                b.buffer_length = sizeof(v.integer);
                break;
            case MYSQL_TYPE_DOUBLE:
                b.buffer = &v.real;
                b.buffer_length = sizeof(v.real);
                break;
            default:
                b.buffer = v.bytes;
                b.buffer_length = sizeof(v.bytes);
            }
        }
        return mysql_stmt_bind_result(stmt, bindings.data()) == 0;
    }

    // Fetch any remaining bytes before publishing the row, even for an unread slot.
    template<class Status> bool finish(MYSQL_STMT *stmt, Status &status) {
        for (size_t i = 0; i < values.size(); ++i) {
            auto &v = values[i];
            if (v.null) continue;
            if (bindings[i].buffer_type == MYSQL_TYPE_STRING && v.length > sizeof(v.bytes)) {
                auto b = bindings[i];
                v.overflow.resize(v.length);
                b.buffer = v.overflow.data();
                b.buffer_length = v.length;
                if (mysql_stmt_fetch_column(stmt, &b, i, 0)) return false;
            } else if (v.error) {
                status.fail(1264, "value out of range for typed cursor slot");
                return false;
            }
        }
        positioned = true;
        return true;
    }

    const slot &at(int64 i, enum_field_types type = MYSQL_TYPE_NULL) const {
        if (!positioned) throw std::logic_error("typed cursor has no current row");
        if (i < 0 || static_cast<size_t>(i) >= values.size())
            throw std::out_of_range("typed cursor slot outside projection");
        if (type != MYSQL_TYPE_NULL && (values[i].type != type || values[i].null))
            throw std::logic_error("typed cursor slot has wrong type or is null");
        return values[i];
    }
};
}
