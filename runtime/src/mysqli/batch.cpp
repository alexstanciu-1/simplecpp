#include "batch.inc"
#include "scpp/detail/trivial_append_cursor.hpp"

namespace scpp::mysqli_api {
bool_t batch_add_ints(const mysqli_batch &batch, const vector_int64 &values) {
    return add_ints(batch, values);
}
bool_t batch_add_floats(const mysqli_batch &batch, const vector_float64 &values) {
    return add_floats(batch, values);
}
bool_t batch_add_strings(const mysqli_batch &batch, const vector_string &values) {
    return add_text(batch, values, MYSQL_TYPE_STRING);
}
bool_t batch_add_blobs(const mysqli_batch &batch, const vector_string &values) {
    return add_text(batch, values, MYSQL_TYPE_BLOB);
}
bool_t execute_id_slice_binds(const mysqli_stmt &stmt, const vector_int64 &ids, int64 offset, int64 count,
                              const string &types, const scalar_bind *tail, size_t tail_count) {
    return execute_id_range(stmt, detail::vector_cursor_access::position_data<int64>(ids), ids.size(),
                            offset, count, types, tail, tail_count);
}
}
