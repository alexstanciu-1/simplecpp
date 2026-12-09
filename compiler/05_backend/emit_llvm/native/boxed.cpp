#include <scpp/boxed.hpp>
#include <new>
#include <scpp/carriers.hpp>
#include <cstdint>
#include <stdexcept>
#include <utility>

extern "C" int64_t scpp_coalesce_checked(int64_t present, int64_t value) {
    if (!present) throw std::domain_error("coalesce_selected_branch_has_no_usable_value_domain");
    return value;
}

extern "C" int64_t scpp_carrier_checked(int64_t present, int64_t value) {
    if (!present) return scpp::nullable_int64{}.value();
    return value;
}

// These stack slots are part of the private x86-64 LLVM entry ABI.
#define SCPP_BOX_BINDINGS(T) \
    static_assert(sizeof(scpp::T) == 24 && alignof(scpp::T) == 8); \
    static_assert(noexcept(std::declval<scpp::T&>() = std::declval<scpp::T&&>())); \
    extern "C" void scpp_##T##_box_append(scpp::T* dst, int64_t value) { dst->append(scpp::T::from_integer(value)); } \
    extern "C" int64_t scpp_##T##_box_size(const scpp::T* src) { return src->container_size(); } \
    extern "C" int64_t scpp_##T##_box_has_index(const scpp::T* src, int64_t key) { return src->source_has(key); } \
    extern "C" void scpp_##T##_box_floating(void* dst, int64_t bits) { new (dst) scpp::T(scpp::T::from_floating(__builtin_bit_cast(double, bits))); } \
    extern "C" void scpp_##T##_box_lookup(const scpp::T* src, const scpp::string* key, void* dst) { new (dst) scpp::T(src->source_read(scpp::boxed_key(*key))); } \
    extern "C" void scpp_##T##_box_lookup_index(const scpp::T* src, int64_t key, void* dst) { new (dst) scpp::T(src->source_read(scpp::boxed_key(key))); } \
    extern "C" void scpp_##T##_box_to_string(const scpp::T* src, void* dst) { new (dst) scpp::string(scpp::boxed_##T##_explicit_cast_string(*src)); } \
    extern "C" void scpp_##T##_box_assign(scpp::T* dst, const scpp::T* src) { *dst = *src; } \
    extern "C" void scpp_##T##_move_replace(scpp::T* dst, scpp::T* src) noexcept { *dst = std::move(*src); } \
    extern "C" void scpp_##T##_box_null(void* dst) { new (dst) scpp::T(); } \
    extern "C" void scpp_##T##_box_boolean(void* dst, int64_t v) { new (dst) scpp::T(scpp::T::from_boolean(v != 0)); } \
    extern "C" void scpp_##T##_box_string(void* dst, const scpp::string* v) { new (dst) scpp::T(scpp::T::from_string(*v)); } \
    extern "C" void scpp_##T##_box_set_index(scpp::T* dst, int64_t key, int64_t v) { dst->source_set(scpp::boxed_key(key), scpp::T::from_integer(v)); } \
    extern "C" int64_t scpp_##T##_box_read_index(const scpp::T* src, int64_t key) { return scpp::boxed_##T##_explicit_cast_int64(src->source_read(scpp::boxed_key(key))); } \
    extern "C" void scpp_##T##_box_container(void* dst) { new (dst) scpp::T(scpp::T::container()); } \
    extern "C" void scpp_##T##_box_integer(void* dst, int64_t value) { new (dst) scpp::T(scpp::T::from_integer(value)); } \
    extern "C" void scpp_##T##_box_copy(void* dst, const scpp::T* src) { new (dst) scpp::T(*src); } \
    extern "C" void scpp_##T##_box_set(scpp::T* dst, const scpp::string* key, int64_t value) { \
        dst->source_set(scpp::boxed_key(*key), scpp::T::from_integer(value)); \
    } \
    extern "C" int64_t scpp_##T##_box_read(const scpp::T* src, const scpp::string* key) { \
        return scpp::boxed_##T##_explicit_cast_int64(src->source_read(scpp::boxed_key(*key))); \
    } \
    extern "C" int64_t scpp_##T##_box_extract(const scpp::T* src) { return scpp::boxed_##T##_explicit_cast_int64(*src); } \
    extern "C" void scpp_##T##_drop(scpp::T* dst) { dst->~T(); }

SCPP_BOX_BINDINGS(mixed)
SCPP_BOX_BINDINGS(dynamic)

#include "../../native/generator_box.hpp"
#define SCPP_BOX_CURSOR(T) \
    extern "C" void* scpp_cursor_copy_##T(const scpp::T* src) { return new scpp_ir::generator_##T(*src); } \
    extern "C" void scpp_cursor_drop_##T(scpp_ir::generator_##T* src) noexcept { delete src; } \
    extern "C" void scpp_cursor_start_##T(scpp_ir::generator_##T* src) { src->start(); } \
    extern "C" void scpp_cursor_replace_##T(scpp_ir::generator_##T* src, void (*factory)(scpp::T*)) { scpp::T value; factory(&value); src->values = static_cast<scpp::T&&>(value); } \
    extern "C" void* scpp_cursor_##T##_result(void (*factory)(scpp::T*)) { scpp::T value; factory(&value); return new scpp_ir::generator_##T(value); } \
    extern "C" void scpp_cursor_release_##T##_result(scpp_ir::generator_##T** slot) noexcept { delete *slot; *slot = nullptr; } \
    extern "C" bool scpp_cursor_next_##T(scpp_ir::generator_##T* src, bool keyed) { return src->advance(keyed); } \
    extern "C" int64_t scpp_cursor_cast_##T(scpp_ir::generator_##T* src) { return scpp::boxed_##T##_explicit_cast_int64(src->current); } \
    extern "C" int64_t scpp_cursor_assign_##T(scpp_ir::generator_##T* src) { return scpp::boxed_##T##_assignment_int64(src->current); } \
    extern "C" void scpp_cursor_key_##T(scpp_ir::generator_##T* src, scpp::string* out) { *out = scpp::boxed_mixed_explicit_cast_string(src->key); }
SCPP_BOX_CURSOR(mixed)
SCPP_BOX_CURSOR(dynamic)
#undef SCPP_BOX_CURSOR
