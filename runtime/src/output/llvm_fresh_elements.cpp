#include <scpp/owner_access.hpp>
#include "../sequence/shared_vector_storage.hpp"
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
// Each flattened field starts on an eight-byte boundary.
enum class Kind : std::uint64_t { integer, text, strong, weak };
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
using Counts = scpp::hash_int64_int64;
static_assert(sizeof(Counts) == 8 && alignof(Counts) <= 8);
class RecordTable : public scpp::detail::hash_storage {
public:
    explicit RecordTable(const MapLayout& desc) : hash_storage(desc.entries) {}
    static std::uint64_t hash(const Key& key) noexcept {
        return scpp::detail::hash_string_bytes(key.data(), key.size());
    }
    scpp::detail::hash_candidate locate(const Key& key, std::uint64_t hash) const noexcept {
        std::uint32_t offset = 0;
        for (;;) {
            auto hit = index.next(hash, offset);
            if (hit.position == UINT32_MAX) return hit;
            auto* entry = data + hit.position * layout.stride;
            if (scpp::detail::hash_string_equal(*reinterpret_cast<const Key*>(entry), key)) return hit;
        }
    }
    Bytes* find(const Key& key, std::uint64_t hash) const noexcept {
        auto hit = locate(key, hash);
        return hit.position == UINT32_MAX ? nullptr : data + hit.position * layout.stride + sizeof(Key);
    }
    bool remove(const Key& key) noexcept {
        auto hit = locate(key, hash(key));
        if (hit.position == UINT32_MAX) return false;
        erase(hit);
        return true;
    }
    bool next(std::int64_t& pos, std::int64_t limit, Key* key, Bytes* value, const Shape& shape) const {
        auto i = static_cast<std::size_t>(pos);
        const auto end = std::min(static_cast<std::size_t>(limit), used);
        while (i < end && !live[i]) ++i;
        if (i >= end) { pos = i; return false; }
        const auto* entry = slot(i);
        copy_one(value, entry + sizeof(Key), shape);
        try {
            if (key) *key = *reinterpret_cast<const Key*>(entry);
        } catch (...) {
            drop_prefix(value, shape, shape.count);
            throw;
        }
        pos = i + 1;
        return true;
    }
    void put(const Key& key, Bytes* value, const Shape& shape) {
        const auto code = hash(key);
        if (auto* old = find(key, code)) {
            drop_prefix(old, shape, shape.count);
            move_one(old, value, shape);
        } else {
            Key owned(key);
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
void fresh_vector_record_append(Storage* dest, const void* src) { dest->append_copy(src); }
std::int64_t fresh_vector_record_size(const Storage* src) noexcept { return src->size(); }
std::int64_t fresh_vector_record_empty(const Storage* src) noexcept { return !src->size(); }
void* fresh_vector_record_at(Storage* src, std::int64_t index, std::int64_t width) { return src->slot(index, width); }
bool fresh_vector_record_advance(const Storage* src, std::int64_t* position, std::int64_t limit, std::int64_t* index) noexcept {
    if (*position >= std::min(limit, static_cast<std::int64_t>(src->size()))) return false;
    *index = (*position)++;
    return true;
}
void fresh_entry_copy(Bytes* dst, const Bytes* src, const Shape* shape) {
    auto* key = new (dst) Key(*reinterpret_cast<const Key*>(src));
    try { copy_one(dst + sizeof(Key), src + sizeof(Key), *shape); }
    catch (...) { key->~Key(); throw; }
}
void fresh_entry_drop(Bytes* entry, const Shape* shape) noexcept {
    drop_prefix(entry + sizeof(Key), *shape, shape->count);
    reinterpret_cast<Key*>(entry)->~Key();
}
void fresh_entry_relocate(Bytes* dst, Bytes* src, const Bytes* live, std::size_t count, const Shape* shape) noexcept {
    const auto stride = sizeof(Key) + shape->width;
    for (std::size_t i = 0; i < count; ++i) if (live[i]) {
        auto* from = src + i * stride;
        auto* to = dst + i * stride;
        new (to) Key(std::move(*reinterpret_cast<Key*>(from)));
        move_one(to + sizeof(Key), from + sizeof(Key), *shape);
        fresh_entry_drop(from, shape);
    }
}
std::uint64_t fresh_entry_hash(const void* entry) noexcept { return RecordTable::hash(*static_cast<const Key*>(entry)); }
void fresh_entry_construct(Bytes* dst, Key* key, Bytes* value, const Shape* shape) noexcept {
    new (dst) Key(std::move(*key));
    move_one(dst + sizeof(Key), value, *shape);
}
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
void* fresh_hash_record_at(const RecordMap* src, const Key* key) {
    auto* found = src->table ? src->table->find(*key, RecordTable::hash(*key)) : nullptr;
    if (!found) throw std::out_of_range("hash_missing_key");
    return found;
}

}
