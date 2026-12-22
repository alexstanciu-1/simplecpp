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

#define SCPP_STORED_WEAK_HASH(T, K, KEY) \
    SCPP_WEAK_HASH(T, K, KEY) \
    extern "C" scpp::application_control** scpp_##T##_current(scpp_ir::T* p, const int64_t* pos) { return &p->current(*pos).control; }

SCPP_STORED_WEAK_HASH(hash_weak_string, const scpp::string*, *key)
SCPP_STORED_WEAK_HASH(hash_weak_integer, int64_t, key)
SCPP_STORED_WEAK_HASH(hash_weak_owner, scpp::application_control* const*, scpp_ir::strong_key(*key))
SCPP_LIVE_WEAK_HASH(hash_live_weak_owner, scpp::application_control* const*, scpp_ir::strong_key(*key))
SCPP_LIVE_WEAK_HASH(hash_live_weak_string, const scpp::string*, *key)
SCPP_LIVE_WEAK_HASH(hash_live_weak_integer, int64_t, key)

#undef SCPP_STORED_WEAK_HASH
#undef SCPP_LIVE_WEAK_HASH
#undef SCPP_WEAK_HASH
