#pragma once
#include "mysqli_provider.hpp"
#include <mysql.h>
#include <atomic>
#include <limits>
#include <vector>

namespace scpp::detail {
// Text pointers are built after the strings reach their final positions. Moving
// a column transfers its vector storage, including the inline strings in it.
struct batch_column {
    batch_column() = default;
    batch_column(batch_column &&) noexcept = default;
    batch_column(const batch_column &) = delete;
    enum_field_types type{};
    std::vector<char> indicators;
    std::vector<int64> integers;
    std::vector<double> reals;
    std::vector<string> strings;
    std::vector<const char *> pointers;
    std::vector<unsigned long> lengths;

    MYSQL_BIND binding(size_t row, bool bulk) {
        MYSQL_BIND b{};
        b.buffer_type = type;
        if (bulk)
            b.u.indicator = indicators.data();
        else if (indicators[row] == STMT_INDICATOR_NULL) {
            b.buffer_type = MYSQL_TYPE_NULL;
            return b;
        }
        if (type == MYSQL_TYPE_LONGLONG)
            b.buffer = &integers[row];
        else if (type == MYSQL_TYPE_DOUBLE)
            b.buffer = &reals[row];
        else {
            b.buffer = bulk ? static_cast<void *>(pointers.data()) : const_cast<char *>(pointers[row]);
            b.length = &lengths[row];
            b.buffer_length = lengths[row];
        }
        return b;
    }
};
struct mysqli_batch_state {
    std::atomic<size_t> references{1};
    std::vector<batch_column> columns;
    bool accepts(int64 count) const {
        return count > 0 && count <= std::numeric_limits<unsigned int>::max() &&
               (columns.empty() || columns.front().indicators.size() == static_cast<size_t>(count));
    }
};
}

namespace scpp::mysqli_api {
// The caller owns both the ID prefix and every scalar binding until execution returns.
bool_t execute_id_range(const mysqli_stmt&, const int64* data, int64 size, int64 offset, int64 count,
                        const string& types, const scalar_bind* tail, size_t tail_count);
}
