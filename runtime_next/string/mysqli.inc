#include "string_list.hpp"
#include <mysqli/batch.inc>

namespace scpp::mysqli_api {
bool_t execute_id_slice_binds(const mysqli_stmt& stmt, const void* input, int64 offset, int64 count,
                              const string& types, const scalar_bind* tail, size_t tail_count) {
    const sdk_detail::list_view<int64> ids(input);
    return execute_id_range(stmt, ids.data(), ids.size(), offset, count, types, tail, tail_count);
}

extern "C" void scpp_db_add_ints(void* output, const void* batch, const void* values) {
    *static_cast<int64*>(output) = add_ints(*static_cast<const mysqli_batch*>(batch), sdk_detail::list_view<int64>(values));
}
extern "C" void scpp_db_add_floats(void* output, const void* batch, const void* values) {
    *static_cast<int64*>(output) = add_floats(*static_cast<const mysqli_batch*>(batch), sdk_detail::list_view<float64>(values));
}
extern "C" void scpp_db_add_strings(void* output, const void* batch, const void* values) {
    *static_cast<int64*>(output) = add_text(*static_cast<const mysqli_batch*>(batch), sdk_detail::string_list(values), MYSQL_TYPE_STRING);
}
extern "C" void scpp_db_add_blobs(void* output, const void* batch, const void* values) {
    *static_cast<int64*>(output) = add_text(*static_cast<const mysqli_batch*>(batch), sdk_detail::string_list(values), MYSQL_TYPE_BLOB);
}
}
