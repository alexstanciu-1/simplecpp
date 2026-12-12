#include <new>
#include <utility>
#include <scpp/hashes.hpp>

// The IR reserves one pointer-sized slot for each concrete native hash.

static_assert(sizeof(scpp::hash_int64_int64) == sizeof(void*) && alignof(scpp::hash_int64_int64) == alignof(void*));
extern "C" void scpp_hash_int64_init(void* dst) noexcept { new (dst) scpp::hash_int64_int64(); }
extern "C" void scpp_hash_int64_copy(void* dst, const scpp::hash_int64_int64* src) { new (dst) scpp::hash_int64_int64(*src); }
extern "C" void scpp_hash_int64_drop(scpp::hash_int64_int64* table) noexcept { table->~hash_int64_int64(); }
extern "C" void scpp_hash_int64_set(scpp::hash_int64_int64* table, int64_t key, int64_t value) { table->set(key, value); }
extern "C" void scpp_hash_int64_append(scpp::hash_int64_int64* table, int64_t value) { table->append(value); }
extern "C" void scpp_hash_string_int64_append(scpp::hash_string_int64* table, const scpp::string* value) { table->append(*value); }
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

extern "C" int64_t scpp_hash_byte_has(const scpp::hash_uint8_int64* table, int64_t key) { return table->has(key); }
extern "C" int64_t scpp_hash_int64_has(const scpp::hash_int64_int64* table, int64_t key) { return table->has(key); }
extern "C" int64_t scpp_hash_string_has(const scpp::hash_int64_string* table, const scpp::string* key) { return table->has(*key); }

#include "../../native/sequence.hpp"
#include "../../native/application_hash.hpp"
#include "../../native/weak_hash.hpp"
using namespace scpp_ir;

// A weak-key map owns one optional table. Key and payload lifetimes belong to its entries.
#define SCPP_WEAK_IDENTITY_STORAGE(TYPE) \
    static_assert(sizeof(TYPE) == sizeof(void*) && alignof(TYPE) == alignof(void*)); \
    extern "C" void scpp_##TYPE##_init(void* dst) noexcept { new (dst) TYPE(); } \
    extern "C" void scpp_##TYPE##_copy(void* dst, const TYPE* src) { new (dst) TYPE(*src); } \
    extern "C" void scpp_##TYPE##_assign(TYPE* dst, const TYPE* src) { *dst = *src; } \
    extern "C" void scpp_##TYPE##_move_replace(TYPE* dst, TYPE* src) noexcept { *dst = std::move(*src); } \
    extern "C" void scpp_##TYPE##_drop(TYPE* table) noexcept { table->~TYPE(); }
SCPP_WEAK_IDENTITY_STORAGE(weak_identity_flags)
SCPP_WEAK_IDENTITY_STORAGE(weak_identity_owners)
#define SCPP_WEAK_IDENTITY_LOOKUP(TYPE) \
    extern "C" int64_t scpp_##TYPE##_has(TYPE* table, scpp::application_control* const* key) { return table->has(strong_key(*key)); } \
    extern "C" int64_t scpp_##TYPE##_remove(TYPE* table, scpp::application_control* const* key) { return table->remove(strong_key(*key)); } \
    extern "C" int64_t scpp_##TYPE##_prune(TYPE* table) { return table->prune_expired(); }
SCPP_WEAK_IDENTITY_LOOKUP(weak_identity_flags)
SCPP_WEAK_IDENTITY_LOOKUP(weak_identity_owners)
#undef SCPP_WEAK_IDENTITY_LOOKUP
extern "C" int64_t scpp_weak_identity_flags_at(weak_identity_flags* table, scpp::application_control* const* key) {
    return table->get(strong_key(*key));
}
extern "C" void scpp_weak_identity_flags_set(weak_identity_flags* table, scpp::application_control* const* key, int64_t value) {
    table->put(strong_key(*key), value != 0);
}
extern "C" void scpp_weak_identity_owners_set(weak_identity_owners* table, scpp::application_control* const* key, scpp::application_control* const* value) {
    table->put(strong_key(*key), strong_key(*value));
}
extern "C" void scpp_weak_identity_owners_read(weak_identity_owners* table, scpp::application_control* const* key, scpp::application_control** out) {
    publish_hash_key(*out, table->get(strong_key(*key)));
}
#define SCPP_WEAK_IDENTITY_CURSOR(TYPE, SLOT) \
    extern "C" void scpp_##TYPE##_begin_live(const TYPE* map, void* dst) { new (dst) hash_identity_cursor(open_identity_cursor(*map)); } \
    extern "C" int64_t scpp_##TYPE##_next_live(const TYPE* map, hash_identity_cursor* cursor, SLOT* value, scpp::application_control** key) { \
        return next_identity(*map, *cursor, *value, key); \
    }
SCPP_WEAK_IDENTITY_CURSOR(weak_identity_flags, int64_t)
SCPP_WEAK_IDENTITY_CURSOR(weak_identity_owners, scpp::application_control*)
#undef SCPP_WEAK_IDENTITY_CURSOR
static_assert(sizeof(hash_identity_cursor) == sizeof(void*) && alignof(hash_identity_cursor) == alignof(void*));
extern "C" void scpp_hash_identity_cursor_drop(hash_identity_cursor* cursor) noexcept { cursor->~hash_identity_cursor(); }
#undef SCPP_WEAK_IDENTITY_STORAGE

#define SCPP_NATIVE_HASH_REPLACE(NAME, TYPE) \
    static_assert(noexcept(std::declval<scpp::TYPE&>() = std::declval<scpp::TYPE&&>())); \
    extern "C" void scpp_##NAME##_move_replace(scpp::TYPE* dst, scpp::TYPE* src) noexcept { *dst = std::move(*src); }
SCPP_NATIVE_HASH_REPLACE(hash_int64, hash_int64_int64)
SCPP_NATIVE_HASH_REPLACE(hash_string, hash_int64_string)
SCPP_NATIVE_HASH_REPLACE(hash_byte, hash_uint8_int64)
SCPP_NATIVE_HASH_REPLACE(hash_string_int64, hash_string_int64)
SCPP_NATIVE_HASH_REPLACE(hash_string_string, hash_string_string)
extern "C" void scpp_hash_string_string_init(void* dst) noexcept { new (dst) scpp::hash_string_string(); }
extern "C" scpp::string* scpp_hash_string_string_slot(scpp::hash_string_string* table, const scpp::string* key) { return &table->checked_slot(*key); }
extern "C" scpp::string* scpp_hash_string_int64_slot(scpp::hash_string_int64* table, int64_t key) { return &table->checked_slot(key); }
#undef SCPP_NATIVE_HASH_REPLACE

#define SCPP_APPLICATION_HASH_REPLACE(NAME, TYPE) \
    extern "C" void scpp_##NAME##_move_replace(TYPE* dst, TYPE* src) noexcept { dst->move_replace(*src); }
SCPP_APPLICATION_HASH_REPLACE(hash_owner, owner_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_callable, callable_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_identity_owner, identity_owner_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_integer_owner, integer_owner_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_vector, vector_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_nested_integer, integer_keyed_hash_table)
SCPP_APPLICATION_HASH_REPLACE(hash_string_integer_table_map, string_integer_table_map)
SCPP_APPLICATION_HASH_REPLACE(hash_string_text_table, string_text_table)
SCPP_APPLICATION_HASH_REPLACE(hash_optional_text, optional_text_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_integer_optional_text, integer_optional_text_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_optional_word, optional_word_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_optional_text_table, optional_text_table)
SCPP_APPLICATION_HASH_REPLACE(hash_string_observer_table, string_observer_table)
SCPP_APPLICATION_HASH_REPLACE(hash_string_integer_owner_table, string_integer_owner_table)
SCPP_APPLICATION_HASH_REPLACE(hash_integer_observer_table, integer_observer_table)
SCPP_APPLICATION_HASH_REPLACE(hash_integer_grouped_owner_table, integer_grouped_owner_table)
SCPP_APPLICATION_HASH_REPLACE(hash_integer_name_owner_table, integer_name_owner_table)
SCPP_APPLICATION_HASH_REPLACE(hash_integer_flag_table, integer_flag_table)
SCPP_APPLICATION_HASH_REPLACE(hash_string_owner_table, string_owner_table)
SCPP_APPLICATION_HASH_REPLACE(hash_nested_string, string_keyed_hash_table)
SCPP_APPLICATION_HASH_REPLACE(hash_string_vector, string_vector_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_string_vector_string, string_text_vector_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_string_vector_table, string_vector_table)
SCPP_APPLICATION_HASH_REPLACE(hash_integer_sequence, integer_sequence_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_string_sequence, string_sequence_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_record, record_hash)
SCPP_APPLICATION_HASH_REPLACE(hash_record_string, string_record_hash)
#undef SCPP_APPLICATION_HASH_REPLACE

extern "C" int64_t scpp_hash_callable_probe(const callable_hash* table, const scpp::string* key, scpp::application_control** out) {
    return table->probe(*key, out);
}
extern "C" int64_t scpp_hash_record_probe(const record_hash* table, int64_t key, void* out) {
    return table->probe(key, out);
}
extern "C" int64_t scpp_hash_record_string_probe(const string_record_hash* table, const scpp::string* key, void* out) {
    return table->probe(*key, out);
}

static_assert(sizeof(callable_hash) == sizeof(void*) && alignof(callable_hash) == alignof(void*));
extern "C" void scpp_hash_callable_init(void* dst) noexcept { new (dst) callable_hash(); }
extern "C" void scpp_hash_callable_assign(callable_hash* dst, const callable_hash* src) { *dst = *src; }
extern "C" void scpp_hash_callable_reserve(callable_hash* table, int64_t count) { table->reserve(count); }
extern "C" void scpp_hash_callable_take(callable_hash* dst, callable_hash* src) noexcept { dst->take(*src); }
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

static int64_t owner_table_key(int64_t key) noexcept { return key; }
static strong_key owner_table_key(scpp::application_control* const* key) { return strong_key(*key); }

#define SCPP_OWNER_VALUE_TABLE(NAME, TABLE, INPUT, KEY) \
    extern "C" int64_t scpp_##NAME##_probe(const TABLE* table, INPUT key, scpp::application_control** out) { return table->probe(owner_table_key(key), out); } \
    extern "C" void scpp_##NAME##_init(void* dst) noexcept { new (dst) TABLE(); } \
    extern "C" void scpp_##NAME##_assign(TABLE* dst, const TABLE* src) { *dst = *src; } \
    extern "C" void scpp_##NAME##_reserve(TABLE* table, int64_t count) { table->reserve(count); } \
    extern "C" void scpp_##NAME##_take(TABLE* dst, TABLE* src) noexcept { dst->take(*src); } \
    extern "C" void scpp_##NAME##_copy(void* dst, const TABLE* src) { new (dst) TABLE(*src); } \
    extern "C" void scpp_##NAME##_drop(TABLE* table) noexcept { table->~TABLE(); } \
    extern "C" void scpp_##NAME##_set(TABLE* table, INPUT key, scpp::application_control* const* value) { table->set(owner_table_key(key), strong_key(*value)); } \
    extern "C" void scpp_##NAME##_read(const TABLE* table, INPUT key, scpp::application_control** out) { publish_hash_key(*out, table->at(owner_table_key(key))); } \
    extern "C" int64_t scpp_##NAME##_size(const TABLE* table) { return table->size(); } \
    extern "C" int64_t scpp_##NAME##_remove(TABLE* table, INPUT key) { return table->remove(owner_table_key(key)); } \
    extern "C" void scpp_##NAME##_require_absent(const TABLE* table, INPUT key) { require_absent(*table, owner_table_key(key)); } \
    extern "C" int64_t scpp_##NAME##_has(const TABLE* table, INPUT key) { return table->has(owner_table_key(key)); } \
    extern "C" int64_t scpp_##NAME##_iteration_limit(const TABLE* table) { return table->iteration_limit(); } \
    extern "C" int64_t scpp_##NAME##_iteration_next(TABLE* table, int64_t* pos, int64_t limit, KEY* key, scpp::application_control** out) { return table->advance(*pos, limit, key, out); } \
    extern "C" int64_t scpp_##NAME##_iteration_value(TABLE* table, int64_t* pos, int64_t limit, scpp::application_control** out) { return table->advance(*pos, limit, static_cast<KEY*>(nullptr), out); } \
    extern "C" int64_t scpp_##NAME##_select(TABLE* table, int64_t* pos, int64_t limit, KEY* key) { return table->select(*pos, limit, key); } \
    extern "C" void* scpp_##NAME##_current(TABLE* table, const int64_t* pos) { return &table->current(*pos).control; }
SCPP_OWNER_VALUE_TABLE(hash_integer_owner, integer_owner_hash, int64_t, int64_t)
SCPP_OWNER_VALUE_TABLE(hash_identity_owner, identity_owner_hash, scpp::application_control* const*, scpp::application_control*)
#undef SCPP_OWNER_VALUE_TABLE
static_assert(sizeof(integer_owner_hash) == sizeof(void*) && alignof(integer_owner_hash) == alignof(void*));

extern "C" int64_t scpp_hash_callable_has(const callable_hash* table, const scpp::string* key) { return table->has(*key); }
extern "C" int64_t scpp_hash_string_int64_has(const scpp::hash_string_int64* table, int64_t key) { return table->has(key); }
extern "C" int64_t scpp_hash_string_string_has(const scpp::hash_string_string* table, const scpp::string* key) { return table->has(*key); }

extern "C" int64_t scpp_hash_string_int64_iteration_limit(const scpp::hash_string_int64* table) {
    return table->iteration_limit();
}
extern "C" int64_t scpp_hash_string_int64_iteration_next(const scpp::hash_string_int64* table,
        int64_t* pos, int64_t limit, scpp::int64* key, scpp::string* out) {
    return table->iteration_next(*pos, limit, *key, *out);
}
extern "C" int64_t scpp_hash_string_int64_iteration_value(const scpp::hash_string_int64* table,
        int64_t* pos, int64_t limit, scpp::string* out) {
    return table->iteration_next(*pos, limit, *out);
}

extern "C" int64_t scpp_hash_string_string_iteration_limit(const scpp::hash_string_string* table) {
    return table->iteration_limit();
}
extern "C" int64_t scpp_hash_string_string_iteration_next(const scpp::hash_string_string* table,
        int64_t* pos, int64_t limit, scpp::string* key, scpp::string* out) {
    return table->iteration_next(*pos, limit, *key, *out);
}
extern "C" int64_t scpp_hash_string_string_iteration_value(const scpp::hash_string_string* table,
        int64_t* pos, int64_t limit, scpp::string* out) {
    return table->iteration_next(*pos, limit, *out);
}

extern "C" int64_t scpp_hash_callable_iteration_limit(const callable_hash* table) { return table->iteration_limit(); }
extern "C" int64_t scpp_hash_callable_iteration_next(callable_hash* table, int64_t* pos, int64_t limit, scpp::string* key, scpp::application_control** out) { return table->advance(*pos, limit, key, out); }
extern "C" int64_t scpp_hash_callable_iteration_value(callable_hash* table, int64_t* pos, int64_t limit, scpp::application_control** out) { return table->advance(*pos, limit, static_cast<scpp::string*>(nullptr), out); }

static_assert(sizeof(owner_hash) == sizeof(void*) && alignof(owner_hash) == alignof(void*));
extern "C" void scpp_hash_owner_init(void* dst) noexcept { new (dst) owner_hash(); }
extern "C" void scpp_hash_owner_copy(void* dst, const owner_hash* src) { new (dst) owner_hash(*src); }
extern "C" void scpp_hash_owner_drop(owner_hash* table) noexcept { table->~owner_hash(); }
extern "C" void scpp_hash_owner_set(owner_hash* table, scpp::application_control* const* key, int64_t value) {
    table->set(strong_key(*key), value);
}
extern "C" void scpp_hash_owner_assign(owner_hash* dst, const owner_hash* src) { *dst = *src; }
extern "C" void scpp_hash_owner_take(owner_hash* dst, owner_hash* src) noexcept { dst->take(*src); }
extern "C" int64_t scpp_hash_owner_has(const owner_hash* table, scpp::application_control* const* key) {
    return table->has(strong_key(*key));
}
extern "C" int64_t scpp_hash_owner_at(const owner_hash* table, scpp::application_control* const* key) {
    return table->at(strong_key(*key));
}
extern "C" int64_t scpp_hash_owner_remove(owner_hash* table, scpp::application_control* const* key) {
    return table->remove(strong_key(*key));
}
extern "C" int64_t scpp_hash_owner_size(const owner_hash* table) { return table->size(); }

#define SCPP_TEXT_HASH_ELEMENT(TYPE) \
    extern "C" const sequence_layout* scpp_seq_##TYPE##_layout() noexcept { return &scpp::detail::vector_element_layout<scpp::TYPE>; } \
    extern "C" void scpp_seq_append_##TYPE(sequence* v, const scpp::TYPE* src) { scpp_ir::append_sequence(*v, *src); } \
    extern "C" void scpp_seq_set_##TYPE(sequence* v, int64_t i, const scpp::TYPE* src) { scpp_ir::set_sequence(*v, i, *src); } \
    extern "C" void* scpp_seq_at_##TYPE(sequence* v, int64_t i) { return v->slot(i, sizeof(scpp::TYPE)); }
SCPP_TEXT_HASH_ELEMENT(hash_string_string)
SCPP_TEXT_HASH_ELEMENT(hash_string_int64)
#undef SCPP_TEXT_HASH_ELEMENT

extern "C" const sequence_layout* scpp_seq_hash_string_layout() noexcept {
    return &scpp::detail::vector_element_layout<scpp::hash_int64_string>;
}
extern "C" void* scpp_seq_at_hash_string(sequence* rows, int64_t index) {
    return rows->slot(index, sizeof(scpp::hash_int64_string));
}
extern "C" void scpp_seq_append_hash_string(sequence* rows, const scpp::hash_int64_string* value) {
    append_sequence(*rows, *value);
}
extern "C" void scpp_seq_set_hash_string(sequence* rows, int64_t index, const scpp::hash_int64_string* value) {
    set_sequence(*rows, index, *value);
}

extern "C" const sequence_layout* scpp_seq_hash_vector_layout() noexcept {
    return &scpp::detail::vector_element_layout<vector_hash>;
}
extern "C" void* scpp_seq_at_hash_vector(sequence* rows, int64_t index) {
    return rows->slot(index, sizeof(vector_hash));
}
extern "C" void scpp_seq_append_hash_vector(sequence* rows, const vector_hash* value) {
    append_sequence(*rows, *value);
}
extern "C" void scpp_seq_set_hash_vector(sequence* rows, int64_t index, const vector_hash* value) {
    set_sequence(*rows, index, *value);
}

extern "C" const sequence_layout* scpp_seq_hash_callable_layout() noexcept {
    return &scpp::detail::vector_element_layout<callable_hash>;
}
extern "C" void* scpp_seq_at_hash_callable(sequence* rows, int64_t index) {
    return rows->slot(index, sizeof(callable_hash));
}
extern "C" void scpp_seq_append_hash_callable(sequence* rows, const callable_hash* value) {
    append_sequence(*rows, *value);
}
extern "C" void scpp_seq_set_hash_callable(sequence* rows, int64_t index, const callable_hash* value) {
    set_sequence(*rows, index, *value);
}

#define SCPP_NESTED_HASH_SEQUENCE(NAME, TYPE) \
    extern "C" const sequence_layout* scpp_seq_##NAME##_layout() noexcept { \
        return &scpp::detail::vector_element_layout<TYPE>; \
    } \
    extern "C" void* scpp_seq_at_##NAME(sequence* rows, int64_t index) { \
        return rows->slot(index, sizeof(TYPE)); \
    } \
    extern "C" void scpp_seq_append_##NAME(sequence* rows, const TYPE* value) { append_sequence(*rows, *value); } \
    extern "C" void scpp_seq_set_##NAME(sequence* rows, int64_t index, const TYPE* value) { set_sequence(*rows, index, *value); }

SCPP_NESTED_HASH_SEQUENCE(hash_nested_string, string_keyed_hash_table)
SCPP_NESTED_HASH_SEQUENCE(hash_nested_integer, integer_keyed_hash_table)
#undef SCPP_NESTED_HASH_SEQUENCE

extern "C" scpp::vector_int64* scpp_hash_vector_slot(vector_hash* table, int64_t key) { return &table->checked_slot(key); }

static_assert(sizeof(string_sequence_hash) == sizeof(void*) && alignof(string_sequence_hash) == alignof(void*));
static_assert(sizeof(string_text_vector_hash) == sizeof(void*) && alignof(string_text_vector_hash) == alignof(void*));
extern "C" void scpp_hash_string_vector_string_init(void* dst) noexcept { new (dst) string_text_vector_hash(); }
extern "C" void scpp_hash_string_vector_string_copy(void* dst, const string_text_vector_hash* src) { new (dst) string_text_vector_hash(*src); }
extern "C" void scpp_hash_string_vector_string_drop(string_text_vector_hash* table) noexcept { table->~string_text_vector_hash(); }
extern "C" void scpp_hash_string_vector_string_assign(string_text_vector_hash* dst, const string_text_vector_hash* src) { *dst = *src; }
extern "C" scpp::vector_string* scpp_hash_string_vector_string_slot(string_text_vector_hash* table, const scpp::string* key) { return &table->checked_slot(*key); }
extern "C" int64_t scpp_hash_string_vector_string_remove(string_text_vector_hash* table, const scpp::string* key) { return table->remove(*key); }
extern "C" void scpp_hash_string_vector_string_set(string_text_vector_hash* table, const scpp::string* key, const scpp::vector_string* src) { table->set(*key, *src); }
extern "C" void scpp_hash_string_vector_string_read(const string_text_vector_hash* table, const scpp::string* key, scpp::vector_string* dst) { *dst = table->at(*key); }
extern "C" void scpp_hash_string_vector_string_require_absent(const string_text_vector_hash* table, const scpp::string* key) { require_absent(*table, *key); }

static const scpp::string& table_key(const scpp::string* key) noexcept { return *key; }
static int64_t table_key(int64_t key) noexcept { return key; }

#define SCPP_VALUE_TABLE(NAME, TYPE, VALUE, KEY, INPUT) \
    static_assert(sizeof(TYPE) == sizeof(void*) && alignof(TYPE) == alignof(void*)); \
    extern "C" void scpp_##NAME##_init(void* dst) noexcept { new (dst) TYPE(); } \
    extern "C" void scpp_##NAME##_take(TYPE* dst, TYPE* src) noexcept { dst->take(*src); } \
    extern "C" void scpp_##NAME##_copy(void* dst, const TYPE* src) { new (dst) TYPE(*src); } \
    extern "C" void scpp_##NAME##_assign(TYPE* dst, const TYPE* src) { *dst = *src; } \
    extern "C" void scpp_##NAME##_drop(TYPE* table) noexcept { table->~TYPE(); } \
    extern "C" void scpp_##NAME##_require_absent(const TYPE* table, INPUT key) { require_absent(*table, table_key(key)); } \
    extern "C" void scpp_##NAME##_set(TYPE* table, INPUT key, const VALUE* src) { table->set(table_key(key), *src); } \
    extern "C" void scpp_##NAME##_read(const TYPE* table, INPUT key, VALUE* dst) { *dst = table->at(table_key(key)); } \
    extern "C" VALUE* scpp_##NAME##_slot(TYPE* table, INPUT key) { return &table->checked_slot(table_key(key)); } \
    extern "C" int64_t scpp_##NAME##_remove(TYPE* table, INPUT key) { return table->remove(table_key(key)); } \
    extern "C" int64_t scpp_##NAME##_size(const TYPE* table) { return table->size(); } \
    extern "C" int64_t scpp_##NAME##_has(const TYPE* table, INPUT key) { return table->has(table_key(key)); } \
    extern "C" int64_t scpp_##NAME##_iteration_limit(const TYPE* table) { return table->iteration_limit(); } \
    extern "C" int64_t scpp_##NAME##_iteration_next(const TYPE* table, int64_t* pos, int64_t limit, KEY* key, VALUE* out) { return table->advance(*pos, limit, key, out); } \
    extern "C" int64_t scpp_##NAME##_iteration_value(const TYPE* table, int64_t* pos, int64_t limit, VALUE* out) { return table->advance(*pos, limit, static_cast<KEY*>(nullptr), out); } \
    extern "C" int64_t scpp_##NAME##_select(const TYPE* table, int64_t* pos, int64_t limit, KEY* key) { return table->select(*pos, limit, key); } \
    extern "C" VALUE* scpp_##NAME##_current(TYPE* table, const int64_t* pos) { return &table->current(*pos); }
SCPP_VALUE_TABLE(hash_string_sequence, string_sequence_hash, sequence, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_integer_sequence, integer_sequence_hash, sequence, int64_t, int64_t)
SCPP_VALUE_TABLE(hash_nested_string, string_keyed_hash_table, scpp::hash_int64_string, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_nested_integer, integer_keyed_hash_table, scpp::hash_int64_int64, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_string_integer_table_map, string_integer_table_map, integer_keyed_hash_table, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_string_text_table, string_text_table, scpp::hash_string_string, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_optional_text, optional_text_hash, scpp::nullable_string, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_integer_optional_text, integer_optional_text_hash, scpp::nullable_string, int64_t, int64_t)
extern "C" void scpp_hash_integer_optional_text_append(integer_optional_text_hash* table, const scpp::nullable_string* value) {
    table->append(*value);
}
extern "C" int64_t scpp_hash_integer_optional_text_has_value(const integer_optional_text_hash* table, int64_t key) noexcept {
    return table->has_value(key);
}
SCPP_VALUE_TABLE(hash_optional_word, optional_word_hash, optional_word, int64_t, int64_t)
extern "C" void scpp_hash_optional_word_append(optional_word_hash* table, const optional_word* value) { table->append(*value); }
extern "C" int64_t scpp_hash_optional_word_probe(const optional_word_hash* table, int64_t key, optional_word* out) {
    *out = {};
    return table->probe(key, out);
}
extern "C" int64_t scpp_hash_optional_word_has_value(const optional_word_hash* table, int64_t key) noexcept {
    return table->has_value(key);
}
extern "C" int64_t scpp_hash_optional_text_has_value(const optional_text_hash* table, const scpp::string* key) noexcept {
    return table->has_value(*key);
}
SCPP_VALUE_TABLE(hash_optional_text_table, optional_text_table, optional_text_hash, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_string_observer_table, string_observer_table, hash_weak_string, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_string_integer_owner_table, string_integer_owner_table, integer_owner_hash, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_string_owner_table, string_owner_table, callable_hash, scpp::string, const scpp::string*)
SCPP_VALUE_TABLE(hash_integer_observer_table, integer_observer_table, hash_weak_string, int64_t, int64_t)
SCPP_VALUE_TABLE(hash_integer_grouped_owner_table, integer_grouped_owner_table, string_integer_owner_table, int64_t, int64_t)
SCPP_VALUE_TABLE(hash_integer_name_owner_table, integer_name_owner_table, callable_hash, int64_t, int64_t)
SCPP_VALUE_TABLE(hash_integer_flag_table, integer_flag_table, scpp::hash_int64_string, int64_t, int64_t)
#undef SCPP_VALUE_TABLE

static_assert(sizeof(string_vector_hash) == sizeof(void*) && alignof(string_vector_hash) == alignof(void*));
extern "C" void scpp_hash_string_vector_init(void* dst) noexcept { new (dst) string_vector_hash(); }
extern "C" void scpp_hash_string_vector_drop(string_vector_hash* table) noexcept { table->~string_vector_hash(); }
extern "C" void scpp_hash_string_vector_set(string_vector_hash* table, const scpp::string* key, const scpp::vector_int64* src) {
    table->set(*key, *src);
}
extern "C" void scpp_hash_string_vector_read(const string_vector_hash* table, const scpp::string* key, scpp::vector_int64* dst) {
    *dst = table->at(*key);
}

extern "C" string_vector_hash* scpp_hash_string_vector_table_slot(string_vector_table* table, const scpp::string* key) { return &table->checked_slot(*key); }
extern "C" scpp::vector_int64* scpp_hash_string_vector_slot(string_vector_hash* table, const scpp::string* key) { return &table->checked_slot(*key); }
extern "C" void scpp_hash_string_vector_take(string_vector_hash* dst, string_vector_hash* src) noexcept { dst->take(*src); }
extern "C" void scpp_hash_string_vector_table_take(string_vector_table* dst, string_vector_table* src) noexcept { dst->take(*src); }
extern "C" void scpp_hash_string_vector_assign(string_vector_hash* dst, const string_vector_hash* src) { *dst = *src; }
extern "C" void scpp_hash_string_vector_copy(void* dst, const string_vector_hash* src) { new (dst) string_vector_hash(*src); }
extern "C" void scpp_hash_string_vector_require_absent(const string_vector_hash* table, const scpp::string* key) { require_absent(*table, *key); }
static_assert(sizeof(string_vector_table) == sizeof(void*) && alignof(string_vector_table) == alignof(void*));
extern "C" void scpp_hash_string_vector_table_init(void* dst) noexcept { new (dst) string_vector_table(); }
extern "C" void scpp_hash_string_vector_table_drop(string_vector_table* table) noexcept { table->~string_vector_table(); }
extern "C" void scpp_hash_string_vector_table_assign(string_vector_table* dst, const string_vector_table* src) { *dst = *src; }
extern "C" void scpp_hash_string_vector_table_copy(void* dst, const string_vector_table* src) { new (dst) string_vector_table(*src); }
extern "C" void scpp_hash_string_vector_table_set(string_vector_table* table, const scpp::string* key, const string_vector_hash* src) { table->set(*key, *src); }
extern "C" void scpp_hash_string_vector_table_read(const string_vector_table* table, const scpp::string* key, string_vector_hash* dst) { *dst = string_vector_hash(table->at(*key)); }
extern "C" void scpp_hash_string_vector_table_require_absent(const string_vector_table* table, const scpp::string* key) { require_absent(*table, *key); }

static_assert(sizeof(vector_hash) == sizeof(void*) && alignof(vector_hash) == alignof(void*));
extern "C" void scpp_hash_vector_init(void* dst) noexcept { new (dst) vector_hash(); }
extern "C" void scpp_hash_vector_take(vector_hash* dst, vector_hash* src) noexcept { dst->take(*src); }
extern "C" void scpp_hash_vector_assign(vector_hash* dst, const vector_hash* src) { *dst = *src; }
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
extern "C" void scpp_hash_record_assign(record_hash* dst, const record_hash* src) { *dst = *src; }
extern "C" void scpp_hash_record_copy(void* dst, const record_hash* src) { new (dst) record_hash(*src); }
extern "C" void scpp_hash_record_drop(record_hash* table) noexcept { table->~record_hash(); }
extern "C" void scpp_hash_record_append(record_hash* table, const void* src, int64_t width) { table->append(record_bytes(src, width)); }
extern "C" void scpp_hash_record_set(record_hash* table, int64_t key, const void* src, int64_t width, record_bytes::destructor drop) {
    table->set(key, record_bytes(src, width, drop));
}
extern "C" void scpp_hash_record_read(const record_hash* table, int64_t key, void* dst) {
    const auto& value = table->at(key);
    __builtin_memcpy(dst, value.data, value.width);
}
extern "C" int64_t scpp_hash_record_has(const record_hash* table, int64_t key) { return table->has(key); }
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
extern "C" void scpp_hash_byte_append(scpp::hash_uint8_int64* table, int64_t value) { table->append(static_cast<scpp::uint8>(value)); }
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

extern "C" int64_t scpp_hash_callable_select(callable_hash* table, int64_t* pos, int64_t limit, scpp::string* key) {
    return table->select(*pos, limit, key);
}
extern "C" void* scpp_hash_callable_current(callable_hash* table, const int64_t* pos) { return &table->current(*pos).control; }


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
extern "C" void scpp_hash_record_string_assign(string_record_hash* dst, const string_record_hash* src) { *dst = *src; }
extern "C" void scpp_hash_record_string_copy(void* dst, const string_record_hash* src) { new (dst) string_record_hash(*src); }
extern "C" void scpp_hash_record_string_drop(string_record_hash* table) noexcept { table->~string_record_hash(); }
extern "C" void scpp_hash_record_string_set(string_record_hash* table, const scpp::string* key, const void* src, int64_t width, record_bytes::destructor drop) {
    table->set(*key, record_bytes(src, width, drop));
}
extern "C" void scpp_hash_record_string_read(const string_record_hash* table, const scpp::string* key, void* dst) {
    const auto& value = table->at(*key);
    __builtin_memcpy(dst, value.data, value.width);
}
extern "C" int64_t scpp_hash_record_string_has(const string_record_hash* table, const scpp::string* key) { return table->has(*key); }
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


#define SCPP_WEAK_HASH(T, K, KEY) \
    static_assert(sizeof(scpp_ir::T) == sizeof(void*) && alignof(scpp_ir::T) == alignof(void*)); \
    extern "C" void scpp_##T##_init(void* p) noexcept { new(p) scpp_ir::T(); } \
    extern "C" void scpp_##T##_copy(void* p, const scpp_ir::T* src) { new(p) scpp_ir::T(*src); } \
    extern "C" void scpp_##T##_assign(scpp_ir::T* p, const scpp_ir::T* src) { *p = *src; } \
    extern "C" void scpp_##T##_take(scpp_ir::T* p, scpp_ir::T* src) noexcept { p->take(*src); } \
    extern "C" void scpp_##T##_move_replace(scpp_ir::T* p, scpp_ir::T* src) noexcept { p->move_replace(*src); } \
    extern "C" void scpp_##T##_drop(scpp_ir::T* p) noexcept { p->~T(); } \
    extern "C" void scpp_##T##_reserve(scpp_ir::T* p, int64_t n) { p->reserve(n); } \
    extern "C" void scpp_##T##_set(scpp_ir::T* p, K key, scpp::application_control* const* val) { p->set(KEY, *val); } \
    extern "C" void scpp_##T##_read(const scpp_ir::T* p, K key, scpp::application_control** out) { p->read_value(KEY, *out); } \
    extern "C" void scpp_##T##_require_absent(const scpp_ir::T* p, K key) { scpp_ir::require_absent(*p, KEY); } \
    extern "C" int64_t scpp_##T##_has(const scpp_ir::T* p, K key) { return p->has(KEY); } \
    extern "C" int64_t scpp_##T##_remove(scpp_ir::T* p, K key) { return p->remove(KEY); } \
    extern "C" int64_t scpp_##T##_size(const scpp_ir::T* p) { return p->size(); } \
    extern "C" int64_t scpp_##T##_iteration_limit(const scpp_ir::T* p) { return p->iteration_limit(); } \
    extern "C" int64_t scpp_##T##_select(const scpp_ir::T* p, int64_t* pos, int64_t limit, scpp_ir::T::key_type* key) { return p->select(*pos, limit, key); } \
    extern "C" int64_t scpp_##T##_iteration_next(const scpp_ir::T* p, int64_t* pos, int64_t limit, scpp_ir::T::key_type* key, scpp::application_control** out) { return p->advance(*pos, limit, key, out); } \
    extern "C" int64_t scpp_##T##_iteration_value(const scpp_ir::T* p, int64_t* pos, int64_t limit, scpp::application_control** out) { return p->advance(*pos, limit, nullptr, out); }

#define SCPP_LIVE_WEAK_HASH(T, K, KEY) \
    SCPP_WEAK_HASH(T, K, KEY) \
    extern "C" void scpp_##T##_lock(scpp_ir::T* p, K key, scpp::application_control** out) { p->lock_entry(KEY, *out); } \
    extern "C" int64_t scpp_##T##_prune(scpp_ir::T* p) { return p->prune_expired(); }

SCPP_WEAK_HASH(hash_weak_string, const scpp::string*, *key)
SCPP_WEAK_HASH(hash_weak_integer, int64_t, key)
SCPP_WEAK_HASH(hash_weak_owner, scpp::application_control* const*, scpp_ir::strong_key(*key))
SCPP_LIVE_WEAK_HASH(hash_live_weak_owner, scpp::application_control* const*, scpp_ir::strong_key(*key))
SCPP_LIVE_WEAK_HASH(hash_live_weak_string, const scpp::string*, *key)
SCPP_LIVE_WEAK_HASH(hash_live_weak_integer, int64_t, key)

#undef SCPP_LIVE_WEAK_HASH
#undef SCPP_WEAK_HASH

#define SCPP_NATIVE_HASH_SELECT(kind, table, key_type) \
    extern "C" int64_t scpp_##kind##_select(const scpp::table* hash, int64_t* pos, int64_t limit, key_type* key) { \
        return hash->iteration_next_key(*pos, limit, *key); \
    }

SCPP_NATIVE_HASH_SELECT(hash_int64, hash_int64_int64, int64_t)
SCPP_NATIVE_HASH_SELECT(hash_string, hash_int64_string, scpp::string)
SCPP_NATIVE_HASH_SELECT(hash_byte, hash_uint8_int64, int64_t)
SCPP_NATIVE_HASH_SELECT(hash_string_int64, hash_string_int64, int64_t)
SCPP_NATIVE_HASH_SELECT(hash_string_string, hash_string_string, scpp::string)

#undef SCPP_NATIVE_HASH_SELECT

static_assert(sizeof(scpp_ir::optional_owner_hash) == 16 && alignof(scpp_ir::optional_owner_hash) == 8);
extern "C" void scpp_optional_owner_hash_init(void* p) noexcept { new (p) scpp_ir::optional_owner_hash(); }
extern "C" void scpp_optional_owner_hash_drop(scpp_ir::optional_owner_hash* p) noexcept { p->~optional(); }
extern "C" void scpp_optional_owner_hash_assign(scpp_ir::optional_owner_hash* dst, const scpp_ir::optional_owner_hash* src) { *dst = *src; }
extern "C" int64_t scpp_optional_owner_hash_present(const scpp_ir::optional_owner_hash* p) noexcept { return p->has_value(); }
extern "C" void scpp_optional_owner_hash_success(scpp_ir::optional_owner_hash* dst, const scpp_ir::callable_hash* src) { *dst = *src; }
extern "C" void scpp_optional_owner_hash_copy_payload(scpp_ir::callable_hash* dst, const scpp_ir::optional_owner_hash* src) { *dst = src->value(); }
