#include <cstddef>
#include <type_traits>
#include "string_list.hpp"
#include <mysqli/batch.inc>

namespace scpp::mysqli_api {
bool_t execute_id_slice_binds(const mysqli_stmt& stmt, const void* input, int64 offset, int64 count,
                              const string& types, const scalar_bind* tail, size_t tail_count) {
    const sdk_detail::list_view<int64> ids(input);
    return execute_id_range(stmt, ids.data(), ids.size(), offset, count, types, tail, tail_count);
}

// Only the stack span is borrowed. bind_slots copies the descriptors, whose addresses
// refer to live caller storage. execute_id_slice_binds consumes its span synchronously.
using detail::db_slot;
static_assert(std::is_standard_layout_v<scalar_bind> && std::is_trivially_copyable_v<scalar_bind>
    && sizeof(scalar_bind) == 16 && alignof(scalar_bind) == 8 && sizeof(scalar_bind::kind) == 4
    && offsetof(scalar_bind, type) == 0 && offsetof(scalar_bind, integer) == 8
    && offsetof(scalar_bind, real) == 8 && offsetof(scalar_bind, text) == 8
    && int(scalar_bind::kind::integer) == 0 && int(scalar_bind::kind::real) == 1
    && int(scalar_bind::kind::text) == 2 && int(scalar_bind::kind::null_value) == 3);
static_assert(std::is_standard_layout_v<db_slot> && std::is_trivially_copyable_v<db_slot>
    && sizeof(db_slot) == 16 && alignof(db_slot) == 8 && sizeof(db_slot::kind) == 4
    && offsetof(db_slot, type) == 0 && offsetof(db_slot, address) == 8
    && int(db_slot::kind::integer) == 0 && int(db_slot::kind::real) == 1
    && int(db_slot::kind::bytes) == 2 && int(db_slot::kind::boxed) == 3);

extern "C" void scpp_mysqli_execute_id_slice_pack(int64* out, const mysqli_stmt* stmt, const void* input,
        int64 offset, int64 count, const string* types, const scalar_bind* tail, size_t length) {
    const auto ok = execute_id_slice_binds(*stmt, input, offset, count, *types, tail, length);
    if (out) *out = ok;
}
extern "C" void scpp_mysqli_bind_param_pack(int64* out, const mysqli_stmt* stmt, const string* types,
        const db_slot* slots, size_t length) {
    const auto ok = bind_slots(*stmt, *types, slots, length);
    if (out) *out = ok;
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
