#include <scpp/owner_access.hpp>
#include "../sequence/shared_vector_storage.hpp"
#include "../sequence/vector_buffer.hpp"
#include <scpp/value_error.hpp>
#include "../hash/hash_storage.hpp"
#include <scpp/string/type.hpp>
#include <scpp/hashes.hpp>
#include <algorithm>
#include <cstddef>
#include <cstdint>
#include <cstring>
#include <new>
#include <utility>

namespace {
using Bytes = unsigned char;
using Storage = scpp::detail::vector_storage;
using Layout = scpp::detail::element_layout;
using Control = scpp::application_control;

// Mirrors the two word fields in each LLVM descriptor row.
// Each offset uses the alignment of the corresponding LLVM field.
enum class Kind : std::uint64_t { integer, text, strong, weak, unsigned32, byte };
struct Field { std::size_t offset; Kind kind; };
struct Shape { std::size_t width, count; const Field* fields; };
static_assert(sizeof(Shape) == 24 && sizeof(Field) == 16 && sizeof(Storage) == 24);
static_assert(sizeof(Layout) == 48 && offsetof(Layout, copy) == 16);

void drop_field(Bytes* slot, Kind kind) noexcept {
    if (kind == Kind::text) reinterpret_cast<scpp::string*>(slot)->~string();
    else if (kind == Kind::strong || kind == Kind::weak) {
        auto* owner = *reinterpret_cast<Control**>(slot);
        if (owner && kind == Kind::strong) owner->release_strong();
        else if (owner) owner->release_weak();
    }
}

void drop_prefix(Bytes* slot, const Shape& shape, std::size_t count) noexcept {
    while (count) {
        const auto& f = shape.fields[--count];
        drop_field(slot + f.offset, f.kind);
    }
}

void copy_one(Bytes* dest, const Bytes* src, const Shape& shape) {
    std::size_t live = 0;
    try {
        for (; live < shape.count; ++live) {
            const auto& f = shape.fields[live];
            auto* to = dest + f.offset;
            auto* from = src + f.offset;
            if (f.kind == Kind::integer) std::memcpy(to, from, sizeof(std::int64_t));
            else if (f.kind == Kind::byte) *to = *from;
            else if (f.kind == Kind::unsigned32) std::memcpy(to, from, sizeof(std::uint32_t));
            else if (f.kind == Kind::text) new (to) scpp::string(*reinterpret_cast<const scpp::string*>(from));
            else {
                auto* owner = *reinterpret_cast<Control* const*>(from);
                if (owner && f.kind == Kind::strong) owner->retain_strong();
                else if (owner) owner->retain_weak();
                new (to) Control*(owner);
            }
        }
    } catch (...) {
        drop_prefix(dest, shape, live);
        throw;
    }
}

void move_one(Bytes* dest, Bytes* src, const Shape& shape) noexcept {
    for (std::size_t i = 0; i < shape.count; ++i) {
        const auto& f = shape.fields[i];
        if (f.kind == Kind::integer) std::memcpy(dest + f.offset, src + f.offset, sizeof(std::int64_t));
        else if (f.kind == Kind::byte) dest[f.offset] = src[f.offset];
        else if (f.kind == Kind::unsigned32) std::memcpy(dest + f.offset, src + f.offset, sizeof(std::uint32_t));
        else if (f.kind == Kind::text) new (dest + f.offset) scpp::string(std::move(*reinterpret_cast<scpp::string*>(src + f.offset)));
        else new (dest + f.offset) Control*(std::exchange(*reinterpret_cast<Control**>(src + f.offset), nullptr));
    }
}
}

namespace {
struct MapLayout {
    scpp::detail::hash_entry_layout entries;
    const Shape* value;
};
using Key = scpp::string;
// Fresh scalar booleans occupy an integer word. This map uses the same slot width.
using Flags = scpp::hash_int64_string;
static_assert(sizeof(Flags) == 8 && alignof(Flags) <= 8);
using Counts = scpp::hash_int64_int64;
static_assert(sizeof(Counts) == 8 && alignof(Counts) <= 8);
class RecordTable : public scpp::detail::hash_storage {
public:
    explicit RecordTable(const MapLayout& desc) : hash_storage(desc.entries) {}
    static std::uint64_t hash(const Key& key) noexcept {
        return scpp::detail::hash_string_bytes(key.data(), key.size());
    }
    static std::uint64_t hash(std::int64_t key) noexcept { return scpp::detail::hash_integer(key); }
    static bool equal(std::int64_t a, std::int64_t b) noexcept { return a == b; }
    static bool equal(const Key& a, const Key& b) noexcept { return scpp::detail::hash_string_equal(a, b); }
    template<class K>
    scpp::detail::hash_candidate locate(const K& key, std::uint64_t hash) const noexcept {
        std::uint32_t offset = 0;
        for (;;) {
            auto hit = index.next(hash, offset);
            if (hit.position == UINT32_MAX) return hit;
            auto* entry = data + hit.position * layout.stride;
            if (equal(*reinterpret_cast<const K*>(entry), key)) return hit;
        }
    }
    template<class K>
    Bytes* find(const K& key, std::uint64_t hash) const noexcept {
        auto hit = locate(key, hash);
        return hit.position == UINT32_MAX ? nullptr : data + hit.position * layout.stride + sizeof(K);
    }
    template<class K>
    Control* retained_owner(const K& key) const noexcept {
        auto* slot = find(key, hash(key));
        auto* owner = slot ? *reinterpret_cast<Control* const*>(slot) : nullptr;
        if (owner) owner->retain_strong();
        return owner;
    }
    template<class K>
    bool remove(const K& key) noexcept {
        auto hit = locate(key, hash(key));
        if (hit.position == UINT32_MAX) return false;
        erase(hit);
        return true;
    }
    template<class K>
    bool next(std::int64_t& pos, std::int64_t limit, K* key, Bytes* value, const Shape& shape) const {
        auto i = static_cast<std::size_t>(pos);
        const auto end = std::min(static_cast<std::size_t>(limit), used);
        while (i < end && !live[i]) ++i;
        if (i >= end) { pos = i; return false; }
        const auto* entry = slot(i);
        copy_one(value, entry + sizeof(K), shape);
        try {
            if (key) *key = *reinterpret_cast<const K*>(entry);
        } catch (...) {
            drop_prefix(value, shape, shape.count);
            throw;
        }
        pos = i + 1;
        return true;
    }
    using hash_storage::reserve_entries;
    template<class K>
    void insert_input(K& key, Bytes* value) {
        const auto code = hash(key);
        if (find(key, code)) throw std::invalid_argument("duplicate_initializer_key");
        insert(&key, value, code);
    }
    template<class K>
    void put(const K& key, Bytes* value, const Shape& shape) {
        const auto code = hash(key);
        if (auto* old = find(key, code)) {
            drop_prefix(old, shape, shape.count);
            move_one(old, value, shape);
        } else {
            K owned(key);
            insert(&owned, value, code);
        }
    }
};
class RecordMap {
public:
    const MapLayout* layout;
    RecordTable* table = nullptr;
    explicit RecordMap(const MapLayout* desc) noexcept : layout(desc) {}
    RecordMap(const RecordMap& other) : layout(other.layout), table(other.table ? new RecordTable(*other.table) : nullptr) {}
    RecordMap(RecordMap&& other) noexcept : layout(other.layout), table(std::exchange(other.table, nullptr)) {}
    ~RecordMap() { delete table; }
};
static_assert(sizeof(RecordMap) == 16 && sizeof(MapLayout) == 64 && sizeof(Key) == 24);
template<class K>
void entry_copy(Bytes* dst, const Bytes* src, const Shape* shape) {
    auto* key = new (dst) K(*reinterpret_cast<const K*>(src));
    try { copy_one(dst + sizeof(K), src + sizeof(K), *shape); }
    catch (...) { key->~K(); throw; }
}
template<class K>
void entry_drop(Bytes* entry, const Shape* shape) noexcept {
    drop_prefix(entry + sizeof(K), *shape, shape->count);
    reinterpret_cast<K*>(entry)->~K();
}
template<class K>
void entry_relocate(Bytes* dst, Bytes* src, const Bytes* live, std::size_t count, const Shape* shape) noexcept {
    const auto stride = sizeof(K) + shape->width;
    for (std::size_t i = 0; i < count; ++i) if (live[i]) {
        auto* from = src + i * stride;
        auto* to = dst + i * stride;
        new (to) K(std::move(*reinterpret_cast<K*>(from)));
        move_one(to + sizeof(K), from + sizeof(K), *shape);
        entry_drop<K>(from, shape);
    }
}
template<class K>
void entry_construct(Bytes* dst, K* key, Bytes* value, const Shape* shape) noexcept {
    new (dst) K(std::move(*key));
    move_one(dst + sizeof(K), value, *shape);
}

}

extern "C" {
void fresh_elements_drop(Bytes* data, std::size_t count, const Shape* shape) noexcept {
    while (count) drop_prefix(data + --count * shape->width, *shape, shape->count);
}
void fresh_elements_copy(Bytes* dst, const Bytes* src, std::size_t count, const Shape* shape) {
    std::size_t live = 0;
    try {
        for (; live < count; ++live) copy_one(dst + live * shape->width, src + live * shape->width, *shape);
    } catch (...) {
        fresh_elements_drop(dst, live, shape);
        throw;
    }
}
void fresh_elements_move(Bytes* dst, Bytes* src, std::size_t count, const Shape* shape) noexcept {
    for (std::size_t i = 0; i < count; ++i) move_one(dst + i * shape->width, src + i * shape->width, *shape);
}
void fresh_elements_shift(Bytes* first, std::size_t count, const Shape* shape) noexcept {
    for (std::size_t i = 0; i < count; ++i) {
        auto* dest = first + i * shape->width;
        drop_prefix(dest, *shape, shape->count);
        move_one(dest, dest + shape->width, *shape);
    }
}
void fresh_vector_record_init(void* dest, const Layout* layout) noexcept { new (dest) Storage(*layout); }
void fresh_vector_record_copy(void* dest, const Storage* src) { new (dest) Storage(*src); }
void fresh_vector_record_return(void* dest, Storage* src) noexcept { new (dest) Storage(std::move(*src)); src->~Storage(); }
void fresh_vector_record_replace(Storage* dest, Storage* src) { *dest = std::move(*src); }
void fresh_vector_record_drop(Storage* src) noexcept { src->~Storage(); }
void fresh_vector_record_clear(Storage* dest) noexcept { dest->clear(); }
std::int64_t fresh_vector_record_capacity(const Storage* src) noexcept { return src->capacity(); }
static std::uint64_t checked_capacity(std::int64_t count, std::size_t width) {
    if (count < 0) throw scpp::ValueError("negative_vector_capacity");
    if (static_cast<std::uint64_t>(count) > scpp::detail::vector_capacity_limit(width))
        throw std::length_error("vector_capacity_out_of_range");
    return static_cast<std::uint64_t>(count);
}
void fresh_vector_record_reserve(Storage* dest, std::int64_t count, std::size_t width) { dest->reserve(checked_capacity(count, width)); }
void fresh_vector_record_compact(Storage* dest, std::int64_t count, std::size_t width) { dest->compact(checked_capacity(count, width)); }
void fresh_vector_record_compact_size(Storage* dest) { dest->compact(dest->size()); }
void fresh_vector_record_append(Storage* dest, const void* src) { dest->append_copy(src); }
std::int64_t fresh_vector_record_size(const Storage* src) noexcept { return src->size(); }
std::int64_t fresh_vector_record_empty(const Storage* src) noexcept { return !src->size(); }
void* fresh_vector_record_at(Storage* src, std::int64_t index, std::int64_t width) { return src->slot(index, width); }
bool fresh_vector_record_contains_owner(const Storage* src, const Control* needle) noexcept {
    for (std::uint64_t i = 0; i < src->size(); ++i) {
        if (*reinterpret_cast<Control* const*>(src->slot(i, sizeof(Control*))) == needle) return true;
    }
    return false;
}
bool fresh_vector_record_advance(const Storage* src, std::int64_t* position, std::int64_t limit, std::int64_t* index) noexcept {
    if (*position >= std::min(limit, static_cast<std::int64_t>(src->size()))) return false;
    *index = (*position)++;
    return true;
}
void fresh_entry_copy(Bytes* dst, const Bytes* src, const Shape* shape) { entry_copy<Key>(dst, src, shape); }
void fresh_entry_relocate(Bytes* dst, Bytes* src, const Bytes* live, std::size_t count, const Shape* shape) noexcept { entry_relocate<Key>(dst, src, live, count, shape); }
void fresh_entry_drop(Bytes* entry, const Shape* shape) noexcept { entry_drop<Key>(entry, shape); }
void fresh_entry_construct(Bytes* dst, Key* key, Bytes* value, const Shape* shape) noexcept { entry_construct<Key>(dst, key, value, shape); }
std::uint64_t fresh_entry_hash(const void* entry) noexcept { return RecordTable::hash(*static_cast<const Key*>(entry)); }
void fresh_integer_entry_copy(Bytes* dst, const Bytes* src, const Shape* shape) { entry_copy<std::int64_t>(dst, src, shape); }
void fresh_integer_entry_relocate(Bytes* dst, Bytes* src, const Bytes* live, std::size_t count, const Shape* shape) noexcept { entry_relocate<std::int64_t>(dst, src, live, count, shape); }
void fresh_integer_entry_drop(Bytes* entry, const Shape* shape) noexcept { entry_drop<std::int64_t>(entry, shape); }
void fresh_integer_entry_construct(Bytes* dst, std::int64_t* key, Bytes* value, const Shape* shape) noexcept { entry_construct<std::int64_t>(dst, key, value, shape); }
std::uint64_t fresh_integer_entry_hash(const void* entry) noexcept { return RecordTable::hash(*static_cast<const std::int64_t*>(entry)); }
void fresh_hash_bool_string_default(void* dst) noexcept { new (dst) Flags(); }
void fresh_hash_bool_string_copy(void* dst, const Flags* src) { new (dst) Flags(*src); }
void fresh_hash_bool_string_return(void* dst, Flags* src) noexcept { new (dst) Flags(std::move(*src)); src->~Flags(); }
void fresh_hash_bool_string_replace(Flags* dst, Flags* src) noexcept { *dst = std::move(*src); }
void fresh_hash_bool_string_drop(Flags* src) noexcept { src->~Flags(); }
std::int64_t fresh_hash_bool_string_at(const Flags* src, const scpp::string* key) { return src->at(*key); }
void fresh_hash_bool_string_set(Flags* dst, const scpp::string* key, std::int64_t value) { dst->set(*key, static_cast<scpp::int64>(value != 0)); }
std::int64_t fresh_hash_bool_string_has(const Flags* src, const scpp::string* key) { return src->has(*key); }
std::int64_t fresh_hash_bool_string_remove(Flags* src, const scpp::string* key) { return src->remove(*key); }
std::int64_t fresh_hash_bool_string_size(const Flags* src) { return src->size(); }
std::int64_t fresh_hash_bool_string_empty(const Flags* src) { return src->empty(); }

void fresh_hash_int64_int64_default(void* dst) noexcept { new (dst) Counts(); }
void fresh_hash_int64_int64_copy(void* dst, const Counts* src) { new (dst) Counts(*src); }
void fresh_hash_int64_int64_return(void* dst, Counts* src) noexcept { new (dst) Counts(std::move(*src)); src->~Counts(); }
void fresh_hash_int64_int64_replace(Counts* dst, Counts* src) noexcept { *dst = std::move(*src); }
void fresh_hash_int64_int64_drop(Counts* src) noexcept { src->~Counts(); }
std::int64_t fresh_hash_int64_int64_at(const Counts* src, std::int64_t key) { return src->at(key); }
std::int64_t* fresh_hash_int64_int64_slot(Counts* src, std::int64_t key) { return &src->checked_slot(key); }
void fresh_hash_int64_int64_set(Counts* dst, std::int64_t key, std::int64_t value) { dst->set(key, value); }
std::int64_t fresh_hash_int64_int64_has(const Counts* src, std::int64_t key) { return src->has(key); }
std::int64_t fresh_hash_int64_int64_remove(Counts* src, std::int64_t key) { return src->remove(key); }
std::int64_t fresh_hash_int64_int64_size(const Counts* src) { return src->size(); }
std::int64_t fresh_hash_int64_int64_empty(const Counts* src) { return src->empty(); }
std::int64_t fresh_hash_int64_int64_limit(const Counts* src) { return src->iteration_limit(); }
bool fresh_hash_int64_int64_advance(const Counts* src, std::int64_t* pos, std::int64_t limit, std::int64_t* key) {
    return src->iteration_next_key(*pos, limit, *key);
}
std::int64_t* fresh_hash_int64_int64_iteration_slot(Counts* src, std::int64_t pos) {
    return &src->iteration_reference(pos);
}
bool fresh_hash_int64_int64_next(const Counts* src, std::int64_t* pos, std::int64_t limit, std::int64_t* value) {
    return src->iteration_next(*pos, limit, *value);
}
bool fresh_hash_int64_int64_key_next(const Counts* src, std::int64_t* pos, std::int64_t limit, std::int64_t* key, std::int64_t* value) {
    return src->iteration_next(*pos, limit, *key, *value);
}

void fresh_hash_record_init(void* dest, const MapLayout* desc) noexcept { new (dest) RecordMap(desc); }
void fresh_hash_record_drop(RecordMap* src) noexcept { src->~RecordMap(); }
void fresh_hash_record_copy(void* dest, const RecordMap* src) { new (dest) RecordMap(*src); }
void fresh_hash_record_return(void* dest, RecordMap* src) noexcept { new (dest) RecordMap(std::move(*src)); src->~RecordMap(); }
void fresh_hash_record_replace(RecordMap* dst, RecordMap* src) noexcept { std::swap(dst->table, src->table); }
void fresh_hash_record_reserve(RecordMap* dest, std::int64_t count) {
    if (count < 0 || count > UINT32_MAX / 2) throw std::length_error("hash_reserve_size_limit");
    if (!count) return;
    if (!dest->table) dest->table = new RecordTable(*dest->layout);
    dest->table->reserve_entries(static_cast<std::size_t>(count));
}
void fresh_hash_record_reserve_input(RecordMap* dest, std::int64_t count) { fresh_hash_record_reserve(dest, count); }
void fresh_hash_record_clear(RecordMap* dest) noexcept { delete std::exchange(dest->table, nullptr); }
void fresh_hash_record_insert_input(RecordMap* dest, Key* key, Bytes* value) {
    dest->table->insert_input(*key, value);
}
void fresh_hash_record_integer_insert_input(RecordMap* dest, std::int64_t key, Bytes* value) {
    dest->table->insert_input(key, value);
}
void fresh_hash_record_set(RecordMap* dest, const Key* key, Bytes* value) {
    if (!dest->table) dest->table = new RecordTable(*dest->layout);
    dest->table->put(*key, value, *dest->layout->value);
}
std::int64_t fresh_hash_record_limit(const RecordMap* src) noexcept { return src->table ? src->table->used : 0; }
bool fresh_hash_record_next(const RecordMap* src, std::int64_t* pos, std::int64_t limit, Key* key, Bytes* value) {
    return src->table && src->table->next(*pos, limit, key, value, *src->layout->value);
}
std::int64_t fresh_hash_record_size(const RecordMap* src) noexcept { return src->table ? src->table->live_size : 0; }
std::int64_t fresh_hash_record_empty(const RecordMap* src) noexcept { return fresh_hash_record_size(src) == 0; }
std::int64_t fresh_hash_record_has(const RecordMap* src, const Key* key) noexcept {
    return src->table && src->table->find(*key, RecordTable::hash(*key));
}
std::int64_t fresh_hash_record_remove(RecordMap* src, const Key* key) noexcept {
    return src->table && src->table->remove(*key);
}
Control* fresh_hash_record_get_or_null(const RecordMap* src, const Key* key) noexcept {
    return src->table ? src->table->retained_owner(*key) : nullptr;
}
Control* fresh_hash_record_integer_get_or_null(const RecordMap* src, std::int64_t key) noexcept {
    return src->table ? src->table->retained_owner(key) : nullptr;
}
void* fresh_hash_record_at(const RecordMap* src, const Key* key) {
    auto* found = src->table ? src->table->find(*key, RecordTable::hash(*key)) : nullptr;
    if (!found) throw std::out_of_range("hash_missing_key");
    return found;
}
void fresh_hash_record_integer_set(RecordMap* dest, std::int64_t key, Bytes* value) {
    if (!dest->table) dest->table = new RecordTable(*dest->layout);
    dest->table->put(key, value, *dest->layout->value);
}
bool fresh_hash_record_integer_next(const RecordMap* src, std::int64_t* pos, std::int64_t limit, std::int64_t* key, Bytes* value) {
    return src->table && src->table->next(*pos, limit, key, value, *src->layout->value);
}
std::int64_t fresh_hash_record_integer_has(const RecordMap* src, std::int64_t key) noexcept {
    return src->table && src->table->find(key, RecordTable::hash(key));
}
std::int64_t fresh_hash_record_integer_remove(RecordMap* src, std::int64_t key) noexcept {
    return src->table && src->table->remove(key);
}
void* fresh_hash_record_integer_at(const RecordMap* src, std::int64_t key) {
    auto* found = src->table ? src->table->find(key, RecordTable::hash(key)) : nullptr;
    if (!found) throw std::out_of_range("hash_missing_key");
    return found;
}


}
