#ifndef SCPP_DETAIL_HASH_STORAGE_HPP
#define SCPP_DETAIL_HASH_STORAGE_HPP
#ifndef SCPP_DETAIL_CONCRETE_INDEX_HPP
#include "concrete_index.hpp"
#endif
#include <new>
#include <utility>
#include <type_traits>

namespace scpp::detail {
// Minimal string publications can omit the source equality operator.
template<class String>
inline bool hash_string_equal(const String& left, const String& right) noexcept {
    if constexpr (requires { left == right; }) return static_cast<bool>(left == right);
    const auto length = left.size();
    return length == right.size() && (!length || std::memcmp(left.data(),right.data(),static_cast<std::size_t>(length)) == 0);
}

// One owner for associative slots, deletion holes and their lookup index.
// Only entry lifetimes and hashing during rebuild depend on the concrete entry.
struct hash_entry_layout {
    std::size_t stride, alignment;
    void (*copy)(void*, const void*);
    void (*relocate)(unsigned char*, unsigned char*, const unsigned char*, std::size_t) noexcept;
    void (*destroy)(void*) noexcept;
    std::uint64_t (*hash)(const void*) noexcept;
    void (*construct)(void*, void*, void*) noexcept;
};

class hash_storage {
protected:
    const hash_entry_layout& layout;
    unsigned char* data = nullptr;
    void deallocate(void* ptr) noexcept {
        if (layout.alignment > __STDCPP_DEFAULT_NEW_ALIGNMENT__)
            ::operator delete(ptr, static_cast<std::align_val_t>(layout.alignment));
        else ::operator delete(ptr);
    }
    unsigned char* slot(std::size_t i) noexcept { return data + layout.stride*i; }
    const unsigned char* slot(std::size_t i) const noexcept { return data + layout.stride*i; }
    explicit hash_storage(const hash_entry_layout& ops) noexcept : layout(ops) {}
    hash_storage(const hash_storage& other) : layout(other.layout) {
        try {
            reserve(other.used);
            used = other.used;
            for (std::size_t i=0; i<used; ++i) if (other.live[i]) {
                layout.copy(slot(i), other.slot(i));
                live[i]=1;
                ++live_size;
            }
            if (live_size) rehash(checked_capacity(std::uint64_t(used)*2),used);
        } catch (...) { release(); throw; }
    }
    hash_storage(hash_storage&& other) noexcept : layout(other.layout) { swap(other); }
    hash_storage& operator=(const hash_storage& other) {
        if (this != &other) { hash_storage copy(other); swap(copy); }
        return *this;
    }
    hash_storage& operator=(hash_storage&& other) noexcept {
        if (this != &other) { clear(); swap(other); }
        return *this;
    }
    ~hash_storage() { release(); }
    void release() noexcept {
        for (std::size_t i=0; i<used; ++i) if (live[i]) layout.destroy(slot(i));
        deallocate(data); ::operator delete(live);
    }
    void swap(hash_storage& other) noexcept {
        std::swap(data,other.data); std::swap(live,other.live);
        std::swap(used,other.used); std::swap(capacity,other.capacity);
        std::swap(live_size,other.live_size); index.swap(other.index);
    }
    void insert(void* key, void* value, std::uint64_t hash) {
        if (used >= UINT32_MAX) throw std::length_error("hash_physical_entry_limit");
        reserve(used+1);
        const auto buckets=index.capacity();
        if (!buckets || std::uint64_t(index.size())+index.deleted() >= std::uint64_t(buckets)*3/4 || !index.holds(used+1)) {
            const auto next=!buckets ? 4 : index.size() >= buckets/2 ? checked_capacity(std::uint64_t(buckets)*2) : buckets;
            rehash(next,used+1);
        }
        layout.construct(slot(used),key,value);
        live[used]=1;
        index.add(hash,static_cast<std::uint32_t>(used));
        ++used; ++live_size;
    }
    void erase(hash_candidate hit) noexcept {
        index.erase(hit.bucket);
        layout.destroy(slot(hit.position));
        live[hit.position]=0;
        --live_size;
    }
public:
    unsigned char* live = nullptr;
    std::size_t used = 0, capacity = 0, live_size = 0;
    concrete_hash_index index;
    static std::uint32_t checked_capacity(std::uint64_t count) {
        if (count > UINT32_MAX) throw std::length_error("hash_index_capacity_limit");
        return static_cast<std::uint32_t>(count);
    }
    void clear() noexcept { hash_storage empty(layout); swap(empty); }
    void reserve(std::size_t required) {
        if (required<=capacity) return;
        const auto limit=static_cast<std::size_t>(PTRDIFF_MAX)/layout.stride;
        if (required>limit) throw std::length_error("hash_physical_entry_limit");
        auto count=capacity ? (capacity>limit/2 ? limit : capacity*2) : (limit<4 ? limit : 4);
        if (count<required) count=required;
        auto* next=static_cast<unsigned char*>(layout.alignment>__STDCPP_DEFAULT_NEW_ALIGNMENT__
            ? ::operator new(count*layout.stride,static_cast<std::align_val_t>(layout.alignment))
            : ::operator new(count*layout.stride));
        unsigned char* next_live;
        try { next_live=static_cast<unsigned char*>(::operator new(count)); }
        catch (...) { deallocate(next); throw; }
        if (used) {
            std::memcpy(next_live,live,used);
            layout.relocate(next,data,live,used);
        }
        std::memset(next_live+used,0,count-used);
        deallocate(data); ::operator delete(live);
        data=next; live=next_live; capacity=count;
    }
    // A hint counts live entries. Preserve cursor positions by reserving past holes.
    void reserve_entries(std::size_t expected) {
        if (expected <= live_size) return;
        const auto additional = expected - live_size;
        if (additional > UINT32_MAX - used) throw std::length_error("hash_reserve_size_limit");
        const auto physical = used + additional;
        const auto buckets = index.capacity();
        const auto occupied = std::uint64_t(expected) + index.deleted();
        reserve(physical);
        if (index.holds(physical) && occupied <= std::uint64_t(buckets) * 3 / 4) return;
        const auto requested = static_cast<std::uint32_t>(expected * 2);
        rehash(buckets >= requested && buckets >= 4 ? buckets : requested >= 4 ? requested : 4, physical);
    }
    void rehash(std::uint32_t buckets,std::size_t count) {
        concrete_hash_index fresh(buckets,count);
        for (std::size_t i=0;i<used;++i) if (live[i])
            fresh.add(layout.hash(slot(i)),static_cast<std::uint32_t>(i));
        index.swap(fresh);
    }
    std::size_t size() const noexcept { return live_size; }
    std::size_t physical_size() const noexcept { return used; }
    unsigned index_bytes() const noexcept { return index.index_bytes(); }
};

template<class K,class V,class Policy> struct hash_table : hash_storage {
    using key_type=K;
    using value_type=V;
    struct entry { K key; V value; };
    static_assert(std::is_nothrow_move_constructible_v<entry> && std::is_nothrow_destructible_v<entry>);
    inline static constexpr hash_entry_layout descriptor{
        sizeof(entry),alignof(entry),
        [](void* dst,const void* src) { ::new(dst) entry(*static_cast<const entry*>(src)); },
        [](unsigned char* dst,unsigned char* src,const unsigned char* flags,std::size_t count) noexcept {
            for (std::size_t i=0;i<count;++i) if (flags[i]) {
                auto* old=reinterpret_cast<entry*>(src+i*sizeof(entry));
                ::new(dst+i*sizeof(entry)) entry(std::move(*old));
                old->~entry();
            }
        },
        [](void* ptr) noexcept { static_cast<entry*>(ptr)->~entry(); },
        [](const void* ptr) noexcept { return Policy::hash_key(static_cast<const entry*>(ptr)->key); },
        [](void* dst,void* key,void* value) noexcept {
            ::new(dst) entry{std::move(*static_cast<K*>(key)),std::move(*static_cast<V*>(value))};
        }
    };
    hash_table() noexcept : hash_storage(descriptor) {}
    entry& at_slot(std::size_t i) noexcept { return *reinterpret_cast<entry*>(data+i*sizeof(entry)); }
    const entry& at_slot(std::size_t i) const noexcept { return *reinterpret_cast<const entry*>(data+i*sizeof(entry)); }
    hash_candidate locate(const K& key,std::uint64_t hash) const noexcept {
        std::uint32_t offset=0;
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
        if (hit.position!=UINT32_MAX) { at_slot(hit.position).value=std::move(value); return; }
        K owned(std::forward<Key>(key));
        insert(&owned,&value,hash);
    }
    void insert_new(K&& key, V&& value, std::uint64_t hash) { insert(&key, &value, hash); }
    void insert_new(K&& key,V&& value) { insert(&key,&value,Policy::hash_key(key)); }
    bool remove(const K& key) noexcept {
        auto hit=locate(key);
        if (hit.position==UINT32_MAX) return false;
        erase(hit);
        return true;
    }
    static value_type& iteration_reference(hash_table* table, std::int64_t position) {
        if (!table || position <= 0) throw std::out_of_range("iteration_bounds");
        const auto slot = static_cast<std::uint64_t>(position - 1);
        if (slot >= table->used || !table->live[slot]) throw std::out_of_range("iteration_bounds");
        return table->at_slot(slot).value;
    }
    const entry* iteration_select(std::int64_t& position, std::int64_t limit) const noexcept {
        auto next = static_cast<std::uint64_t>(position);
        const auto end = static_cast<std::uint64_t>(limit) < used ? static_cast<std::uint64_t>(limit) : used;
        while (next < end && !live[next]) ++next;
        position = static_cast<std::int64_t>(next);
        return next < end ? &at_slot(next) : nullptr;
    }
    bool iteration_next(std::int64_t& position, std::int64_t limit, value_type& value, key_type* key = nullptr) const {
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
