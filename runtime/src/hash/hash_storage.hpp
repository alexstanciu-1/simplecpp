#ifndef SCPP_DETAIL_HASH_STORAGE_HPP
#define SCPP_DETAIL_HASH_STORAGE_HPP
#ifndef SCPP_DETAIL_CONCRETE_INDEX_HPP
#include "concrete_index.hpp"
#endif
#ifndef SCPP_DETAIL_COLLECTION_OPERATIONS_HPP
#include <scpp/detail/collection_operations.hpp>
#endif

namespace scpp::detail {
// Minimal string publications can omit the source equality operator.
template<class String>
inline bool hash_string_equal(const String& left, const String& right) noexcept {
    if constexpr (requires { left == right; }) return static_cast<bool>(left == right);
    const auto length = left.size();
    return length == right.size() && (!length || __builtin_memcmp(left.data(),right.data(),static_cast<::size_t>(length)) == 0);
}

// One owner for associative slots, deletion holes and their lookup index.
// Only entry lifetimes and hashing during rebuild depend on the concrete entry.
struct hash_entry_layout {
    ::size_t stride, alignment;
    void (*copy)(void*, const void*);
    void (*relocate)(unsigned char*, unsigned char*, const unsigned char*, ::size_t) noexcept;
    void (*destroy)(void*) noexcept;
    ::uint64_t (*hash)(const void*) noexcept;
    void (*construct)(void*, void*, void*) noexcept;
};

class hash_storage {
protected:
    const hash_entry_layout& layout;
    unsigned char* data = nullptr;
    void deallocate(void* ptr) noexcept;
    unsigned char* slot(::size_t i) noexcept { return data + layout.stride*i; }
    const unsigned char* slot(::size_t i) const noexcept { return data + layout.stride*i; }
    explicit hash_storage(const hash_entry_layout& ops) noexcept : layout(ops) {}
    hash_storage(const hash_storage& other);
    hash_storage(hash_storage&& other) noexcept;
    hash_storage& operator=(const hash_storage& other);
    hash_storage& operator=(hash_storage&& other) noexcept;
    ~hash_storage();
    void release() noexcept;
    void swap(hash_storage& other) noexcept;
    void insert(void* key, void* value, ::uint64_t hash);
    void erase(hash_candidate hit) noexcept;
public:
    unsigned char* live = nullptr;
    ::size_t used = 0, capacity = 0, live_size = 0;
    concrete_hash_index index;
    static ::uint32_t checked_capacity(::uint64_t count);
    void clear() noexcept;
    void reserve(::size_t required);
    // A hint counts live entries. Preserve cursor positions by reserving past holes.
    void reserve_entries(::size_t expected);
    void rehash(::uint32_t buckets,::size_t count);
    ::size_t size() const noexcept { return live_size; }
    ::size_t physical_size() const noexcept { return used; }
    unsigned index_bytes() const noexcept { return index.index_bytes(); }
};

template<class K,class V,class Policy> struct hash_table : hash_storage {
    using key_type=K;
    using value_type=V;
    struct entry { K key; V value; };
    static_assert(__is_nothrow_constructible(entry, entry&&) && __is_nothrow_destructible(entry));
    inline static constexpr hash_entry_layout descriptor{
        sizeof(entry),alignof(entry),
        [](void* dst,const void* src) { ::new (::scpp::detail::collection_slot{dst}) entry(*static_cast<const entry*>(src)); },
        [](unsigned char* dst,unsigned char* src,const unsigned char* flags,::size_t count) noexcept {
            for (::size_t i=0;i<count;++i) if (flags[i]) {
                auto* old=reinterpret_cast<entry*>(src+i*sizeof(entry));
                ::new (::scpp::detail::collection_slot{dst+i*sizeof(entry)}) entry(static_cast<entry&&>(*old));
                old->~entry();
            }
        },
        [](void* ptr) noexcept { static_cast<entry*>(ptr)->~entry(); },
        [](const void* ptr) noexcept { return Policy::hash_key(static_cast<const entry*>(ptr)->key); },
        [](void* dst,void* key,void* value) noexcept {
            ::new (::scpp::detail::collection_slot{dst}) entry{static_cast<K&&>(*static_cast<K*>(key)),static_cast<V&&>(*static_cast<V*>(value))};
        }
    };
    using hash_storage::erase;
    hash_table() noexcept : hash_storage(descriptor) {}
    entry& at_slot(::size_t i) noexcept { return *reinterpret_cast<entry*>(data+i*sizeof(entry)); }
    const entry& at_slot(::size_t i) const noexcept { return *reinterpret_cast<const entry*>(data+i*sizeof(entry)); }
    hash_candidate locate(const K& key,::uint64_t hash) const noexcept {
        ::uint32_t offset=0;
        for (;;) {
            auto hit=index.next(hash,offset);
            if (hit.position==UINT32_MAX || Policy::equal_key(at_slot(hit.position).key,key)) return hit;
        }
    }
    hash_candidate locate(const K& key) const noexcept { return locate(key,Policy::hash_key(key)); }
    const V* find(const K& key) const noexcept {
        auto hit=locate(key);
        return hit.position==UINT32_MAX ? nullptr : &at_slot(hit.position).value;
    }
    template<class Key> void set(Key&& key,V value) {
        const auto hash=Policy::hash_key(key);
        auto hit=locate(key,hash);
        if (hit.position!=UINT32_MAX) { at_slot(hit.position).value=static_cast<V&&>(value); return; }
        K owned(static_cast<Key&&>(key));
        insert(&owned,&value,hash);
    }
    void insert_new(K&& key, V&& value, ::uint64_t hash) { insert(&key, &value, hash); }
    void insert_new(K&& key,V&& value) { insert(&key,&value,Policy::hash_key(key)); }
    bool remove(const K& key) noexcept {
        auto hit=locate(key);
        if (hit.position==UINT32_MAX) return false;
        erase(hit);
        return true;
    }
    static value_type& iteration_reference(hash_table* table, ::int64_t position) {
        if (!table || position <= 0) ::scpp::detail::collection_bounds("iteration_bounds");
        const auto slot = static_cast<::uint64_t>(position - 1);
        if (slot >= table->used || !table->live[slot]) ::scpp::detail::collection_bounds("iteration_bounds");
        return table->at_slot(slot).value;
    }
    const entry* iteration_select(::int64_t& position, ::int64_t limit) const noexcept {
        auto next = static_cast<::uint64_t>(position);
        const auto end = static_cast<::uint64_t>(limit) < used ? static_cast<::uint64_t>(limit) : used;
        while (next < end && !live[next]) ++next;
        position = static_cast<::int64_t>(next);
        return next < end ? &at_slot(next) : nullptr;
    }
    bool iteration_next(::int64_t& position, ::int64_t limit, value_type& value, key_type* key = nullptr) const {
        auto selected_position = position;
        const auto* item = iteration_select(selected_position, limit);
        if (!item) { position = selected_position; return false; }
        value_type selected = item->value;
        if (key) { key_type selected_key = item->key; *key = static_cast<key_type&&>(selected_key); }
        value = static_cast<value_type&&>(selected);
        position = selected_position + 1;
        return true;
    }
};
} // namespace scpp::detail
#endif
