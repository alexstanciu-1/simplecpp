#include <stdint.h>
#include <stdexcept>

extern "C" int64_t* scpp_scalar_element(int64_t* data, int64_t size, int64_t index) {
    if (index < 0 || index >= size) throw std::out_of_range("sequence_index_out_of_range");
    return data + index;
}

#include <new>
#include <scpp/vectors.hpp>
#include <scpp/string.hpp>
#include <scpp/carriers.hpp>

static_assert(sizeof(scpp::vector_bool_t) == 3 * sizeof(int64_t) && alignof(scpp::vector_bool_t) <= alignof(int64_t));
extern "C" void scpp_vector_bool_t_init(void* slot) noexcept { new (slot) scpp::vector_bool_t(); }
extern "C" void scpp_vector_bool_t_copy(void* slot, const scpp::vector_bool_t* src) { new (slot) scpp::vector_bool_t(*src); }
extern "C" void scpp_vector_bool_t_drop(scpp::vector_bool_t* value) noexcept { value->~vector_bool_t(); }
extern "C" void scpp_vector_bool_t_assign(scpp::vector_bool_t* target, const scpp::vector_bool_t* source) { *target = *source; }

static_assert(__is_nothrow_assignable(scpp::vector_bool_t&, scpp::vector_bool_t&&));
extern "C" void scpp_vector_bool_t_move_replace(scpp::vector_bool_t* target, scpp::vector_bool_t* source) noexcept {
    *target = static_cast<scpp::vector_bool_t&&>(*source);
}

// Opaque local storage in the LLVM emitter is four aligned i64 words.
static_assert(sizeof(scpp::vector_string) == 24 && alignof(scpp::vector_string) == 8);
extern "C" void scpp_vector_string_init(void* slot) noexcept { new (slot) scpp::vector_string(); }
extern "C" void scpp_vector_string_drop(scpp::vector_string* v) noexcept { v->~vector_string(); }
extern "C" void scpp_vector_string_copy(void* slot, const scpp::vector_string* src) { new (slot) scpp::vector_string(*src); }
extern "C" void scpp_vector_string_append(scpp::vector_string* v, const scpp::string* value) { v->append(*value); }
extern "C" void scpp_vector_string_set(scpp::vector_string* v, int64_t index, const scpp::string* value) { v->set(index, *value); }
extern "C" int64_t scpp_vector_string_size(const scpp::vector_string* v) { return v->size(); }
extern "C" void scpp_vector_string_read(const scpp::vector_string* v, int64_t index, void* out) { new (out) scpp::string(v->at(index)); }
using vector_i64 = scpp::vector_int64;
static_assert(sizeof(vector_i64) == 24 && alignof(vector_i64) == 8);
extern "C" void scpp_vec_from_pack(void* out, const int64_t* values, int64_t count) {
    vector_i64 result;
    result.reserve(count);
    for (int64_t i = 0; i < count; ++i) result.append(values[i]);
    new (out) vector_i64(static_cast<vector_i64&&>(result));
}
extern "C" void scpp_vec_init(void* slot) noexcept { new (slot) vector_i64(); }
extern "C" void scpp_vec_copy(void* slot, const vector_i64* src) { new (slot) vector_i64(*src); }
extern "C" void scpp_vec_drop(vector_i64* v) noexcept { v->~vector_i64(); }
extern "C" int64_t scpp_vec_size(const vector_i64* v) { return v->size(); }
extern "C" void scpp_vec_append(vector_i64* v, int64_t value) { v->append(value); }
extern "C" void scpp_vec_set(vector_i64* v, int64_t index, int64_t value) { v->set(index, value); }
extern "C" int64_t scpp_vec_at(const vector_i64* v, int64_t index) { return v->at(index); }
extern "C" bool scpp_vec_next(const vector_i64* v, int64_t* pos, int64_t limit, int64_t* out) {
    return v->iteration_next(*pos, limit, *out);
}
extern "C" void scpp_vec_read_all(const vector_i64* v, int64_t* out, int64_t size) {
    for (int64_t i = 0; i < size; ++i) out[i] = v->at(i);
}

#include <scpp/fixed_array.hpp>
extern "C" int64_t scpp_fixed_index(int64_t index, int64_t limit) {
    return scpp::fixed_array_index(index, limit);
}

#include "../../native/sequence.hpp"
using scpp_ir::sequence;
using scpp_ir::sequence_layout;

// The selected destination append emits {ptr, ptr, i32, i32} field accesses.
namespace scpp::detail {
struct llvm_sequence_layout_check {
    static_assert(__is_standard_layout(vector_storage));
    static_assert(offsetof(vector_storage, data_) == 8);
    static_assert(offsetof(vector_storage, size_) == 16 && sizeof(vector_storage::size_) == 4);
    static_assert(offsetof(vector_storage, capacity_) == 20 && sizeof(vector_storage::capacity_) == 4);
};
}
// Every qualified wrapper is pointer-interconvertible with its sole storage member or base.
static_assert(__is_standard_layout(scpp::vector_int64) && __is_standard_layout(scpp::vector_string));
static_assert(__is_standard_layout(scpp::vector_bool_t) && __is_standard_layout(scpp::vector_float64));
static_assert(sizeof(scpp::vector_float64) == 24 && alignof(scpp::vector_float64) == 8);
static_assert(__is_standard_layout(sequence));
static_assert(sizeof(sequence) == 24 && alignof(sequence) == 8);
extern "C" void scpp_seq_init(void* out, const sequence_layout* layout) { new (out) sequence(*layout); }
extern "C" void scpp_seq_assign(sequence* dst, const sequence* src) { *dst = sequence(*src); }
extern "C" void scpp_seq_replace(sequence* dst, sequence* src) noexcept { *dst = static_cast<sequence&&>(*src); }
extern "C" void scpp_seq_copy(void* out, const sequence* src) { new (out) sequence(*src); }
extern "C" void scpp_seq_drop(sequence* v) noexcept { v->~sequence(); }
// Keep the width argument for existing callers. The retained layout owns the physical stride.
extern "C" [[noreturn]] void scpp_buffer_failure(int code) { scpp_ir::buffer_failure(code); }
extern "C" void scpp_seq_truncate(sequence* v, int64_t n) {
    if (static_cast<uint64_t>(n) > v->size()) scpp_ir::buffer_failure(2);
    v->resize(static_cast<uint64_t>(n), nullptr);
}
extern "C" void scpp_seq_reserve(scpp::detail::vector_storage* v, int64_t count, size_t) { v->checked_reserve(count); }
extern "C" void scpp_seq_append_snapshot(scpp::detail::vector_storage* v, const void* snapshot) { v->append_copy(snapshot); }
extern "C" void* scpp_seq_fresh_slot(sequence* v, size_t width) { return v->fresh_slot(width); }
extern "C" void scpp_seq_finish_append(sequence* v) noexcept { v->finish_append(); }
extern "C" void scpp_seq_clear(scpp::detail::vector_storage* v) noexcept { v->clear(); }
extern "C" int64_t scpp_seq_remove(scpp::detail::vector_storage* v, int64_t index) noexcept {
    return index >= 0 && v->remove(static_cast<uint64_t>(index));
}
extern "C" int64_t scpp_seq_size(const sequence* v) noexcept { return v->size(); }
extern "C" int64_t scpp_seq_capacity(const sequence* v) noexcept { return v->capacity(); }
extern "C" void scpp_seq_compact_size(sequence* v) { v->compact(v->size()); }
extern "C" void scpp_seq_compact(sequence* v, int64_t count, size_t width) { scpp_ir::compact_sequence(*v, count, width); }
extern "C" void scpp_seq_resize(scpp::detail::vector_storage* v, int64_t count, const void* fill, size_t) { v->checked_resize(count, fill); }
extern "C" void* scpp_seq_at(sequence* v, int64_t index, size_t width) { return v->slot(index, width); }
extern "C" void scpp_seq_append_record(sequence* v, const void* src, scpp_ir::sequence_drop drop) {
    scpp_ir::append_record(*v, src, drop);
}
extern "C" void scpp_seq_set_record(sequence* v, int64_t i, const void* src, size_t width, scpp_ir::sequence_drop drop) {
    scpp_ir::set_record(*v, i, src, width, drop);
}
extern "C" const sequence_layout* scpp_seq_owner_layout() noexcept { return &scpp_ir::shared_elements; }
extern "C" void scpp_seq_append_owner(sequence* v, const scpp_ir::sequence_owner* src) { v->append_copy(src); }
extern "C" void scpp_seq_set_owner(sequence* v, int64_t i, const scpp_ir::sequence_owner* src) { scpp_ir::set_owner(*v, i, *src); }
extern "C" scpp_ir::sequence_owner* scpp_seq_at_owner(sequence* v, int64_t i) { return &scpp_ir::owner_slot(*v, i); }
extern "C" const sequence_layout* scpp_seq_weak_layout() noexcept { return &scpp_ir::weak_elements; }
extern "C" void scpp_seq_append_weak(sequence* v, const scpp_ir::sequence_owner* src) { v->append_copy(src); }
extern "C" void scpp_seq_set_weak(sequence* v, int64_t i, const scpp_ir::sequence_owner* src) { scpp_ir::set_owner<true>(*v, i, *src); }
extern "C" scpp_ir::sequence_owner* scpp_seq_at_weak(sequence* v, int64_t i) { return &scpp_ir::owner_slot(*v, i); }
extern "C" const sequence_layout* scpp_seq_vector_string_layout() noexcept { return &scpp::detail::vector_element_layout<scpp::vector_string>; }
extern "C" const sequence_layout* scpp_seq_string_layout() noexcept { return &scpp::detail::vector_element_layout<scpp::string>; }
extern "C" void scpp_seq_append_string(sequence* v, const scpp::string* value) { v->append_copy(value); }
extern "C" void scpp_seq_set_string(sequence* v, int64_t i, const scpp::string* value) { scpp_ir::set_sequence(*v, i, *value); }
extern "C" void* scpp_seq_at_string(sequence* v, int64_t i) { return v->slot(i, sizeof(scpp::string)); }
extern "C" const sequence_layout* scpp_seq_nullable_string_layout() noexcept { return &scpp::detail::vector_element_layout<scpp::nullable_string>; }
extern "C" void scpp_seq_append_nullable_string(sequence* v, const scpp::nullable_string* value) { scpp_ir::append_sequence(*v, *value); }
extern "C" void scpp_seq_set_nullable_string(sequence* v, int64_t i, const scpp::nullable_string* value) { scpp_ir::set_sequence(*v, i, *value); }
extern "C" void* scpp_seq_at_nullable_string(sequence* v, int64_t i) { return v->slot(i, sizeof(scpp::nullable_string)); }
extern "C" void scpp_seq_append_vector_string(sequence* v, const scpp::vector_string* src) { scpp_ir::append_sequence(*v, *src); }
extern "C" void scpp_seq_set_vector_string(sequence* v, int64_t i, const scpp::vector_string* src) { scpp_ir::set_sequence(*v, i, *src); }
extern "C" void* scpp_seq_at_vector_string(sequence* v, int64_t i) { return v->slot(i, sizeof(scpp::vector_string)); }

extern "C" const sequence_layout* scpp_seq_nested_layout() { return &scpp::detail::vector_element_layout<sequence>; }
extern "C" const sequence_layout* scpp_seq_vector_layout() { return &scpp::detail::vector_element_layout<vector_i64>; }
extern "C" void scpp_seq_append_nested(sequence* v, const sequence* src) { scpp_ir::append_sequence(*v, *src); }
extern "C" void scpp_seq_set_nested(sequence* v, int64_t i, const sequence* src) { scpp_ir::set_sequence(*v, i, *src); }
extern "C" void scpp_seq_append_vector(sequence* v, const vector_i64* src) { scpp_ir::append_sequence(*v, *src); }
extern "C" void scpp_seq_set_vector(sequence* v, int64_t i, const vector_i64* src) { scpp_ir::set_sequence(*v, i, *src); }
extern "C" void* scpp_seq_at_nested(sequence* v, int64_t i) { return v->slot(i, sizeof(sequence)); }
extern "C" void* scpp_seq_at_vector(sequence* v, int64_t i) { return v->slot(i, sizeof(vector_i64)); }

#include "../../native/generator_vector.hpp"
using scpp_ir::generator_vector;
extern "C" generator_vector* scpp_cursor_copy_vector(const vector_i64* src) { return new generator_vector(*src); }
extern "C" void scpp_cursor_drop_vector(generator_vector* frame) noexcept { delete frame; }
extern "C" void scpp_cursor_start_vector(generator_vector* frame) { frame->start(); }
extern "C" void scpp_cursor_clear_vector(generator_vector* frame) { frame->values.clear(); }
extern "C" bool scpp_cursor_next_vector(generator_vector* frame) { return frame->advance(); }
extern "C" int64_t scpp_cursor_vec_size(const generator_vector* cursor) noexcept { return cursor->values.size(); }
extern "C" int64_t scpp_cursor_vec_at(const generator_vector* cursor, int64_t index) { return cursor->values.at(index); }
extern "C" void scpp_cursor_decimal_key(scpp::string* key, int64_t value) { *key = scpp::str::format_int64(value); }
extern "C" int64_t scpp_cursor_current_vector(const generator_vector* frame) noexcept { return frame->current; }

extern "C" void scpp_vector_assign(scpp::vector_int64* dst, const scpp::vector_int64* src) { *dst = *src; }
extern "C" void scpp_vector_move_replace(vector_i64* dst, vector_i64* src) noexcept { *dst = static_cast<vector_i64&&>(*src); }
extern "C" void* scpp_vec_slot(scpp::vector_int64* vector, int64_t key) { return &vector->iteration_reference(key); }

extern "C" void scpp_vector_string_default_field(void* slot) noexcept {
    static_assert(noexcept(scpp::vector_string{}));
    new (slot) scpp::vector_string();
}
extern "C" void scpp_vector_string_destroy_field(scpp::vector_string* slot) noexcept { slot->~vector_string(); }
extern "C" void scpp_vector_string_move_replace(scpp::vector_string* slot, scpp::vector_string* source) noexcept {
    *slot = static_cast<scpp::vector_string&&>(*source);
}
extern "C" void scpp_vector_string_assign(scpp::vector_string* slot, const scpp::vector_string* value) { *slot = *value; }

// LLVM's indirect vector return assigns into an initialized destination.
extern "C" vector_i64* scpp_cursor_vector_result(void (*factory)(vector_i64*)) {
    vector_i64 result;
    factory(&result);
    return new vector_i64(static_cast<vector_i64&&>(result));
}
extern "C" void scpp_cursor_release_vector_result(vector_i64** slot) noexcept {
    delete *slot;
    *slot = nullptr;
}

extern "C" void scpp_member_reset_vector(vector_i64* slot) noexcept { *slot = vector_i64{}; }

static_assert(sizeof(scpp_ir::optional_sequence) == 32 && alignof(scpp_ir::optional_sequence) == 8);
extern "C" void scpp_optional_sequence_init(void* p) noexcept { new (p) scpp_ir::optional_sequence(); }
extern "C" void scpp_optional_sequence_drop(scpp_ir::optional_sequence* p) noexcept { p->~optional(); }
extern "C" void scpp_optional_sequence_assign(scpp_ir::optional_sequence* dst, const scpp_ir::optional_sequence* src) { *dst = *src; }
extern "C" int64_t scpp_optional_sequence_present(const scpp_ir::optional_sequence* p) noexcept { return p->has_value(); }
extern "C" void scpp_optional_sequence_success(scpp_ir::optional_sequence* dst, const scpp_ir::sequence* src) { *dst = *src; }
extern "C" scpp_ir::sequence* scpp_optional_sequence_payload(scpp_ir::optional_sequence* src) { return &src->value(); }
extern "C" void scpp_optional_sequence_copy_payload(scpp_ir::sequence* dst, const scpp_ir::optional_sequence* src) { *dst = src->value(); }
