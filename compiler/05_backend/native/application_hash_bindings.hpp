#ifndef SCPP_IR_APPLICATION_HASH_BINDINGS_HPP
#define SCPP_IR_APPLICATION_HASH_BINDINGS_HPP

// Use after application_hash.hpp in both the compiled and generated ABI adapters.
namespace scpp_ir {
inline const scpp::string& hash_binding_key(const scpp::string* key) noexcept { return *key; }
inline int64_t hash_binding_key(int64_t key) noexcept { return key; }
}

#define SCPP_TABLE_HAS(NAME, TYPE, INPUT) \
    extern "C" int64_t scpp_##NAME##_has(const TYPE* table, INPUT key) { return table->has(scpp_ir::hash_binding_key(key)); }

#define SCPP_VALUE_TABLE(NAME, TYPE, VALUE, KEY, INPUT) \
    static_assert(sizeof(TYPE) == sizeof(void*) && alignof(TYPE) == alignof(void*)); \
    extern "C" void scpp_##NAME##_init(void* dst) noexcept { new (dst) TYPE(); } \
    extern "C" void scpp_##NAME##_take(TYPE* dst, TYPE* src) noexcept { dst->take(*src); } \
    extern "C" void scpp_##NAME##_copy(void* dst, const TYPE* src) { new (dst) TYPE(*src); } \
    extern "C" void scpp_##NAME##_assign(TYPE* dst, const TYPE* src) { *dst = *src; } \
    extern "C" void scpp_##NAME##_drop(TYPE* table) noexcept { table->~TYPE(); } \
    extern "C" void scpp_##NAME##_require_absent(const TYPE* table, INPUT key) { require_absent(*table, scpp_ir::hash_binding_key(key)); } \
    extern "C" void scpp_##NAME##_set(TYPE* table, INPUT key, const VALUE* src) { table->set(scpp_ir::hash_binding_key(key), *src); } \
    extern "C" void scpp_##NAME##_read(const TYPE* table, INPUT key, VALUE* dst) { *dst = table->at(scpp_ir::hash_binding_key(key)); } \
    extern "C" VALUE* scpp_##NAME##_slot(TYPE* table, INPUT key) { return &table->checked_slot(scpp_ir::hash_binding_key(key)); } \
    extern "C" int64_t scpp_##NAME##_remove(TYPE* table, INPUT key) { return table->remove(scpp_ir::hash_binding_key(key)); } \
    extern "C" int64_t scpp_##NAME##_size(const TYPE* table) { return table->size(); } \
    SCPP_TABLE_HAS(NAME, TYPE, INPUT) \
    extern "C" int64_t scpp_##NAME##_iteration_limit(const TYPE* table) { return table->iteration_limit(); } \
    extern "C" int64_t scpp_##NAME##_iteration_next(const TYPE* table, int64_t* pos, int64_t limit, KEY* key, VALUE* out) { return table->advance(*pos, limit, key, out); } \
    extern "C" int64_t scpp_##NAME##_iteration_value(const TYPE* table, int64_t* pos, int64_t limit, VALUE* out) { return table->advance(*pos, limit, static_cast<KEY*>(nullptr), out); } \
    extern "C" int64_t scpp_##NAME##_select(const TYPE* table, int64_t* pos, int64_t limit, KEY* key) { return table->select(*pos, limit, key); } \
    extern "C" VALUE* scpp_##NAME##_current(TYPE* table, const int64_t* pos) { return &table->current(*pos); }

#endif
