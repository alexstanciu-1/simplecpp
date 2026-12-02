#include "batch.hpp"

namespace scpp::mysqli_api {
using namespace detail;

mysqli_batch batch_create() {
    return mysqli_batch_access::adopt(new mysqli_batch_state);
}

template<class Values, class Fill>
static bool add_column(const mysqli_batch &batch, const Values &values, enum_field_types type, Fill fill) {
    auto *s = mysqli_batch_access::get(batch);
    if (!s || !s->accepts(values.size()))
        return false;
    batch_column column;
    column.type = type;
    column.indicators.resize(values.size());
    fill(column);
    s->columns.push_back(std::move(column));
    return true;
}
bool_t batch_add_ints(const mysqli_batch &batch, const vector_int64 &values) {
    return add_column(batch, values, MYSQL_TYPE_LONGLONG, [&](batch_column &column) {
        column.integers.reserve(values.size());
        for (int64 i = 0; i < values.size(); ++i)
            column.integers.push_back(values.at(i));
    });
}
bool_t batch_add_floats(const mysqli_batch &batch, const vector_float64 &values) {
    return add_column(batch, values, MYSQL_TYPE_DOUBLE, [&](batch_column &column) {
        column.reals.reserve(values.size());
        for (int64 i = 0; i < values.size(); ++i)
            column.reals.push_back(values.at(i));
    });
}
static bool add_text(const mysqli_batch &batch, const vector_string &values, enum_field_types type) {
    return add_column(batch, values, type, [&](batch_column &column) {
        column.strings.reserve(values.size());
        column.pointers.reserve(values.size());
        column.lengths.reserve(values.size());
        for (int64 i = 0; i < values.size(); ++i) {
            auto &s = column.strings.emplace_back(values.at(i));
            column.pointers.push_back(s.data());
            column.lengths.push_back(s.size());
        }
    });
}
bool_t batch_add_strings(const mysqli_batch &batch, const vector_string &values) {
    return add_text(batch, values, MYSQL_TYPE_STRING);
}
bool_t batch_add_blobs(const mysqli_batch &batch, const vector_string &values) {
    return add_text(batch, values, MYSQL_TYPE_BLOB);
}
bool_t batch_set_null(const mysqli_batch &batch, int64 column, int64 row) {
    auto *s = mysqli_batch_access::get(batch);
    if (!s || column < 0 || static_cast<size_t>(column) >= s->columns.size())
        return false;
    auto &indicators = s->columns[column].indicators;
    if (row < 0 || static_cast<size_t>(row) >= indicators.size())
        return false;
    indicators[row] = STMT_INDICATOR_NULL;
    return true;
}
void batch_clear(const mysqli_batch &batch) {
    if (auto *s = mysqli_batch_access::get(batch))
        s->columns.clear();
}
}
