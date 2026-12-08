#include <new>
#include <scpp/hashes.hpp>

// The IR reserves one pointer-sized slot for each concrete native hash.

static_assert(sizeof(scpp::hash_int64_int64) == sizeof(void*) && alignof(scpp::hash_int64_int64) == alignof(void*));
extern "C" void scpp_hash_int64_init(void* dst) noexcept { new (dst) scpp::hash_int64_int64(); }
extern "C" void scpp_hash_int64_copy(void* dst, const scpp::hash_int64_int64* src) { new (dst) scpp::hash_int64_int64(*src); }
extern "C" void scpp_hash_int64_drop(scpp::hash_int64_int64* table) noexcept { table->~hash_int64_int64(); }
extern "C" void scpp_hash_int64_set(scpp::hash_int64_int64* table, int64_t key, int64_t value) { table->set(key, value); }
extern "C" int64_t scpp_hash_int64_at(const scpp::hash_int64_int64* table, int64_t key) { return table->at(key); }
extern "C" int64_t scpp_hash_int64_iteration_limit(const scpp::hash_int64_int64* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_int64_iteration_next(const scpp::hash_int64_int64* table, int64_t* pos, int64_t limit,
        scpp::int64* key, int64_t* out) {
    return table->iteration_next(*pos, limit, *key, *out);
}

static_assert(sizeof(scpp::hash_int64_string) == sizeof(void*) && alignof(scpp::hash_int64_string) == alignof(void*));
extern "C" void scpp_hash_string_init(void* dst) noexcept { new (dst) scpp::hash_int64_string(); }
extern "C" void scpp_hash_string_copy(void* dst, const scpp::hash_int64_string* src) { new (dst) scpp::hash_int64_string(*src); }
extern "C" void scpp_hash_string_drop(scpp::hash_int64_string* table) noexcept { table->~hash_int64_string(); }
extern "C" void scpp_hash_string_set(scpp::hash_int64_string* table, const scpp::string* key, int64_t value) { table->set(*key, value); }
extern "C" int64_t scpp_hash_string_at(const scpp::hash_int64_string* table, const scpp::string* key) { return table->at(*key); }
extern "C" int64_t scpp_hash_string_iteration_limit(const scpp::hash_int64_string* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_string_iteration_next(const scpp::hash_int64_string* table, int64_t* pos, int64_t limit,
        scpp::string* key, int64_t* out) {
    return table->iteration_next(*pos, limit, *key, *out);
}

#include "../../native/application_hash.hpp"
using namespace scpp_ir;

static_assert(sizeof(callable_hash) == sizeof(void*) && alignof(callable_hash) == alignof(void*));
extern "C" void scpp_hash_callable_init(void* dst) noexcept { new (dst) callable_hash(); }
extern "C" void scpp_hash_callable_copy(void* dst, const callable_hash* src) { new (dst) callable_hash(*src); }
extern "C" void scpp_hash_callable_drop(callable_hash* table) noexcept { table->~callable_hash(); }
extern "C" void scpp_hash_callable_set(callable_hash* table, const scpp::string* key, scpp::application_control* const* value) {
    table->set(*key, strong_key(*value));
}
extern "C" void scpp_hash_callable_read(const callable_hash* table, const scpp::string* key, scpp::application_control** out) {
    publish_hash_key(*out, table->at(*key));
}
extern "C" int64_t scpp_hash_callable_size(const callable_hash* table) { return table->size(); }
extern "C" int64_t scpp_hash_callable_remove(callable_hash* table, const scpp::string* key) { return table->remove(*key); }
extern "C" void scpp_hash_callable_require_absent(const callable_hash* table, const scpp::string* key) { require_absent(*table, *key); }

static_assert(sizeof(owner_hash) == sizeof(void*) && alignof(owner_hash) == alignof(void*));
extern "C" void scpp_hash_owner_init(void* dst) noexcept { new (dst) owner_hash(); }
extern "C" void scpp_hash_owner_copy(void* dst, const owner_hash* src) { new (dst) owner_hash(*src); }
extern "C" void scpp_hash_owner_drop(owner_hash* table) noexcept { table->~owner_hash(); }
extern "C" void scpp_hash_owner_set(owner_hash* table, scpp::application_control* const* key, int64_t value) {
    table->set(strong_key(*key), value);
}
extern "C" int64_t scpp_hash_owner_at(const owner_hash* table, scpp::application_control* const* key) {
    return table->at(strong_key(*key));
}
extern "C" int64_t scpp_hash_owner_remove(owner_hash* table, scpp::application_control* const* key) {
    return table->remove(strong_key(*key));
}
extern "C" int64_t scpp_hash_owner_size(const owner_hash* table) { return table->size(); }

static_assert(sizeof(vector_hash) == sizeof(void*) && alignof(vector_hash) == alignof(void*));
extern "C" void scpp_hash_vector_init(void* dst) noexcept { new (dst) vector_hash(); }
extern "C" void scpp_hash_vector_copy(void* dst, const vector_hash* src) { new (dst) vector_hash(*src); }
extern "C" void scpp_hash_vector_drop(vector_hash* table) noexcept { table->~vector_hash(); }
extern "C" void scpp_hash_vector_set(vector_hash* table, int64_t key, const scpp::vector_int64* src) {
    table->set(key, *src);
}
extern "C" void scpp_hash_vector_read(const vector_hash* table, int64_t key, scpp::vector_int64* dst) {
    *dst = table->at(key);
}

static_assert(sizeof(record_hash) == sizeof(void*) && alignof(record_hash) == alignof(void*));
extern "C" void scpp_hash_record_init(void* dst) noexcept { new (dst) record_hash(); }
extern "C" void scpp_hash_record_copy(void* dst, const record_hash* src) { new (dst) record_hash(*src); }
extern "C" void scpp_hash_record_drop(record_hash* table) noexcept { table->~record_hash(); }
extern "C" void scpp_hash_record_set(record_hash* table, int64_t key, const void* src, int64_t width, record_bytes::destructor drop) {
    table->set(key, record_bytes(src, width, drop));
}
extern "C" void scpp_hash_record_read(const record_hash* table, int64_t key, void* dst) {
    const auto& value = table->at(key);
    __builtin_memcpy(dst, value.data, value.width);
}
extern "C" int64_t scpp_hash_record_size(const record_hash* table) { return table->size(); }
extern "C" int64_t scpp_hash_vector_size(const vector_hash* table) { return table->size(); }
extern "C" int64_t scpp_hash_string_size(const scpp::hash_int64_string* table) { return table->size(); }
extern "C" int64_t scpp_hash_int64_size(const scpp::hash_int64_int64* table) { return table->size(); }
extern "C" int64_t scpp_hash_record_remove(record_hash* table, int64_t key) { return table->remove(key); }
extern "C" int64_t scpp_hash_vector_remove(vector_hash* table, int64_t key) { return table->remove(key); }
extern "C" int64_t scpp_hash_string_remove(scpp::hash_int64_string* table, const scpp::string* key) { return table->remove(*key); }
extern "C" int64_t scpp_hash_int64_remove(scpp::hash_int64_int64* table, int64_t key) { return table->remove(key); }

static_assert(sizeof(nested_hash) == sizeof(void*) && alignof(nested_hash) == alignof(void*));
extern "C" void scpp_hash_nested_init(void* dst) noexcept { new (dst) nested_hash(); }
extern "C" void scpp_hash_nested_copy(void* dst, const nested_hash* src) { new (dst) nested_hash(*src); }
extern "C" void scpp_hash_nested_drop(nested_hash* table) noexcept { table->~nested_hash(); }
extern "C" void scpp_hash_nested_set(nested_hash* table, int64_t key, const scpp::hash_int64_int64* src) {
    table->set(key, *src);
}
extern "C" void scpp_hash_nested_read(const nested_hash* table, int64_t key, scpp::hash_int64_int64* dst) {
    *dst = table->at(key);
}

extern "C" int64_t scpp_hash_nested_size(const nested_hash* table) { return table->size(); }
extern "C" int64_t scpp_hash_nested_remove(nested_hash* table, int64_t key) { return table->remove(key); }

extern "C" int64_t scpp_hash_record_iteration_limit(const record_hash* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_record_iteration_next(const record_hash* table, int64_t* pos, int64_t limit, int64_t* key, void* out) {
    return table->advance(*pos, limit, key, out);
}
extern "C" int64_t scpp_hash_record_iteration_value(const record_hash* table, int64_t* pos, int64_t limit, void* out) {
    return table->advance(*pos, limit, static_cast<int64_t*>(nullptr), out);
}

extern "C" int64_t scpp_hash_owner_iteration_limit(const owner_hash* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_owner_iteration_next(const owner_hash* table, int64_t* pos, int64_t limit, scpp::application_control** key, int64_t* out) {
    return table->advance(*pos, limit, key, out);
}
extern "C" int64_t scpp_hash_owner_iteration_value(const owner_hash* table, int64_t* pos, int64_t limit, int64_t* out) {
    return table->advance(*pos, limit, static_cast<scpp::application_control**>(nullptr), out);
}

extern "C" int64_t scpp_hash_vector_iteration_limit(const vector_hash* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_vector_iteration_next(const vector_hash* table, int64_t* pos, int64_t limit, int64_t* key, scpp::vector_int64* out) {
    return table->advance(*pos, limit, key, out);
}
extern "C" int64_t scpp_hash_vector_iteration_value(const vector_hash* table, int64_t* pos, int64_t limit, scpp::vector_int64* out) {
    return table->advance(*pos, limit, static_cast<int64_t*>(nullptr), out);
}

extern "C" int64_t scpp_hash_nested_iteration_limit(const nested_hash* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_nested_iteration_next(const nested_hash* table, int64_t* pos, int64_t limit, int64_t* key, scpp::hash_int64_int64* out) {
    return table->advance(*pos, limit, key, out);
}
extern "C" int64_t scpp_hash_nested_iteration_value(const nested_hash* table, int64_t* pos, int64_t limit, scpp::hash_int64_int64* out) {
    return table->advance(*pos, limit, static_cast<int64_t*>(nullptr), out);
}

static_assert(sizeof(scpp::hash_uint8_int64) == sizeof(void*) && alignof(scpp::hash_uint8_int64) == alignof(void*));
extern "C" void scpp_hash_byte_init(void* dst) noexcept { new (dst) scpp::hash_uint8_int64(); }
extern "C" void scpp_hash_byte_copy(void* dst, const scpp::hash_uint8_int64* src) { new (dst) scpp::hash_uint8_int64(*src); }
extern "C" void scpp_hash_byte_drop(scpp::hash_uint8_int64* table) noexcept { table->~hash_uint8_int64(); }
extern "C" void scpp_hash_byte_set(scpp::hash_uint8_int64* table, int64_t key, int64_t value) { table->set(key, static_cast<scpp::uint8>(value)); }
extern "C" int64_t scpp_hash_byte_at(const scpp::hash_uint8_int64* table, int64_t key) { return table->at(key); }
extern "C" int64_t scpp_hash_byte_remove(scpp::hash_uint8_int64* table, int64_t key) { return table->remove(key); }
extern "C" int64_t scpp_hash_byte_iteration_limit(const scpp::hash_uint8_int64* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_byte_iteration_next(const scpp::hash_uint8_int64* table, int64_t* pos, int64_t limit,
        int64_t* key, scpp::uint8* out) {
    return table->iteration_next(*pos, limit, *key, *out);
}
extern "C" void* scpp_hash_byte_current(scpp::hash_uint8_int64* table, const int64_t* pos) { return &table->iteration_reference(*pos); }
extern "C" int64_t scpp_hash_byte_size(const scpp::hash_uint8_int64* table) { return table->size(); }
extern "C" void scpp_hash_byte_require_absent(const scpp::hash_uint8_int64* table, int64_t key) { require_absent(*table, key); }

extern "C" void scpp_hash_int64_require_absent(const scpp::hash_int64_int64* table, int64_t key) { require_absent(*table, key); }
extern "C" void scpp_hash_string_require_absent(const scpp::hash_int64_string* table, const scpp::string* key) { require_absent(*table, *key); }
extern "C" void scpp_hash_owner_require_absent(const owner_hash* table, scpp::application_control* const* key) { require_absent(*table, strong_key(*key)); }
extern "C" void scpp_hash_vector_require_absent(const vector_hash* table, int64_t key) { require_absent(*table, key); }
extern "C" void scpp_hash_record_require_absent(const record_hash* table, int64_t key) { require_absent(*table, key); }
extern "C" void scpp_hash_nested_require_absent(const nested_hash* table, int64_t key) { require_absent(*table, key); }

extern "C" int64_t scpp_hash_record_select(record_hash* table, int64_t* pos, int64_t limit, int64_t* key) {
    return table->select(*pos, limit, key);
}
extern "C" void* scpp_hash_record_current(record_hash* table, const int64_t* pos) { return table->current(*pos).data; }

extern "C" int64_t scpp_hash_vector_select(vector_hash* table, int64_t* pos, int64_t limit, int64_t* key) {
    return table->select(*pos, limit, key);
}
extern "C" void* scpp_hash_vector_current(vector_hash* table, const int64_t* pos) { return &table->current(*pos); }

extern "C" int64_t scpp_hash_owner_select(owner_hash* table, int64_t* pos, int64_t limit, scpp::application_control** key) {
    return table->select(*pos, limit, key);
}
extern "C" void* scpp_hash_owner_current(owner_hash* table, const int64_t* pos) { return &table->current(*pos); }

extern "C" int64_t scpp_hash_nested_select(nested_hash* table, int64_t* pos, int64_t limit, int64_t* key) {
    return table->select(*pos, limit, key);
}
extern "C" void* scpp_hash_nested_current(nested_hash* table, const int64_t* pos) { return &table->current(*pos); }

extern "C" void scpp_hash_string_assign(scpp::hash_int64_string* dst, const scpp::hash_int64_string* src) { *dst = *src; }
extern "C" void scpp_hash_byte_assign(scpp::hash_uint8_int64* dst, const scpp::hash_uint8_int64* src) { *dst = *src; }
extern "C" void scpp_hash_int64_assign(scpp::hash_int64_int64* dst, const scpp::hash_int64_int64* src) { *dst = *src; }
extern "C" void* scpp_hash_int64_current(scpp::hash_int64_int64* table, const int64_t* pos) { return &table->iteration_reference(*pos); }
extern "C" void* scpp_hash_string_current(scpp::hash_int64_string* table, const int64_t* pos) { return &table->iteration_reference(*pos); }

extern "C" void scpp_hash_int64_reserve(scpp::hash_int64_int64* table, int64_t count) { table->reserve(count); }
extern "C" void scpp_hash_string_reserve(scpp::hash_int64_string* table, int64_t count) { table->reserve(count); }
extern "C" void scpp_hash_byte_reserve(scpp::hash_uint8_int64* table, int64_t count) { table->reserve(count); }
extern "C" void scpp_hash_record_reserve(record_hash* table, int64_t count) { table->reserve(count); }
extern "C" void scpp_hash_record_take(record_hash* dst, record_hash* src) noexcept { dst->take(*src); }
extern "C" void scpp_hash_record_insert(record_hash* table, int64_t key, const void* src, int64_t width, record_bytes::destructor drop) {
    table->insert_record(key, src, width, drop);
}

static_assert(sizeof(string_record_hash) == sizeof(void*) && alignof(string_record_hash) == alignof(void*));
extern "C" void scpp_hash_record_string_init(void* dst) noexcept { new (dst) string_record_hash(); }
extern "C" void scpp_hash_record_string_copy(void* dst, const string_record_hash* src) { new (dst) string_record_hash(*src); }
extern "C" void scpp_hash_record_string_drop(string_record_hash* table) noexcept { table->~string_record_hash(); }
extern "C" void scpp_hash_record_string_set(string_record_hash* table, const scpp::string* key, const void* src, int64_t width, record_bytes::destructor drop) {
    table->set(*key, record_bytes(src, width, drop));
}
extern "C" void scpp_hash_record_string_read(const string_record_hash* table, const scpp::string* key, void* dst) {
    const auto& value = table->at(*key);
    __builtin_memcpy(dst, value.data, value.width);
}
extern "C" int64_t scpp_hash_record_string_size(const string_record_hash* table) { return table->size(); }
extern "C" int64_t scpp_hash_record_string_remove(string_record_hash* table, const scpp::string* key) { return table->remove(*key); }
extern "C" int64_t scpp_hash_record_string_iteration_limit(const string_record_hash* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_record_string_iteration_next(const string_record_hash* table, int64_t* pos, int64_t limit, scpp::string* key, void* out) {
    return table->advance(*pos, limit, key, out);
}
extern "C" int64_t scpp_hash_record_string_iteration_value(const string_record_hash* table, int64_t* pos, int64_t limit, void* out) {
    return table->advance(*pos, limit, static_cast<scpp::string*>(nullptr), out);
}
extern "C" void scpp_hash_record_string_require_absent(const string_record_hash* table, const scpp::string* key) { require_absent(*table, *key); }
extern "C" int64_t scpp_hash_record_string_select(string_record_hash* table, int64_t* pos, int64_t limit, scpp::string* key) {
    return table->select(*pos, limit, key);
}
extern "C" void* scpp_hash_record_string_current(string_record_hash* table, const int64_t* pos) { return table->current(*pos).data; }
extern "C" void scpp_hash_record_string_reserve(string_record_hash* table, int64_t count) { table->reserve(count); }
extern "C" void scpp_hash_record_string_take(string_record_hash* dst, string_record_hash* src) noexcept { dst->take(*src); }
extern "C" void scpp_hash_record_string_insert(string_record_hash* table, const scpp::string* key, const void* src, int64_t width, record_bytes::destructor drop) {
    table->insert_record(*key, src, width, drop);
}

#include "../../native/generator_hash.hpp"
using scpp_ir::generator_hash;
extern "C" generator_hash* scpp_cursor_copy_hash(const scpp::hash_int64_string* src) { return new generator_hash(*src); }
extern "C" void scpp_cursor_drop_hash(generator_hash* frame) noexcept { delete frame; }
extern "C" void scpp_cursor_start_hash(generator_hash* frame) { frame->start(); }
extern "C" void scpp_cursor_clear_hash(generator_hash* frame) { frame->values.clear(); }
extern "C" bool scpp_cursor_next_hash(generator_hash* frame, bool keyed) { return frame->advance(keyed); }
extern "C" scpp::int64 scpp_cursor_current_hash(const generator_hash* frame) noexcept { return frame->current; }
extern "C" void scpp_cursor_key_hash(const generator_hash* frame, scpp::string* key) { *key = frame->key; }
extern "C" generator_hash* scpp_cursor_hash_result(void (*factory)(scpp::hash_int64_string*)) {
    scpp::hash_int64_string result;
    factory(&result);
    return new generator_hash(static_cast<scpp::hash_int64_string&&>(result));
}
extern "C" void scpp_cursor_release_hash_result(generator_hash** slot) noexcept {
    delete *slot;
    *slot = nullptr;
}
