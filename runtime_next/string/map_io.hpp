#pragma once
#include "string_list.hpp"
#include "generic_storage.hpp"

extern "C" int64_t g_key_hash_word(const void*) noexcept;
extern "C" int64_t g_key_hash_text(const void*) noexcept;

namespace scpp::sdk_detail {
// The provider consumes only the requested projections during put and has.
template<class T> inline constexpr scpp_generic::element_descriptor map_element{
    {sizeof(T), alignof(T), scpp_generic::copy<T>, scpp_generic::drop<T>, nullptr},
    INT64_MIN, INT64_MAX, scpp_generic::commit<T>, scpp_generic::replace<T>
};
template<class K> int64_t map_hash(const void* key) noexcept {
    if constexpr (std::is_same_v<K,string>) return g_key_hash_text(key);
    else {
        static_assert(std::is_same_v<K,int64>);
        return g_key_hash_word(key);
    }
}
template<class K> int64_t map_equal(const void* a, const void* b) noexcept {
    return *static_cast<const K*>(a) == *static_cast<const K*>(b);
}

// Lifetime stays local until a complete staged output replaces all four live prefixes.
template<class Value, class Key>
class staged_map {
    scpp_ir::buffer_owner<Key> keys;
    scpp_ir::buffer_owner<Value> values;
    scpp_ir::buffer_owner<int64> hashes, buckets;
public:
    void put(const Key&, const Value&);
    bool has(const Key&) const;
    void set(const Key& key, const Value& value) { put(key, value); }
    staged_map& storage() noexcept {
        static_assert(std::is_standard_layout_v<staged_map> && sizeof(staged_map) == 4 * sizeof(scpp_ir::buffer_header));
        return *this;
    }
    template<class Table>
    void replace_columns(void* k, void* v, void* h, void* b, Table& columns) {
        // The destination owns record shells. Convert only complete columns using its descriptor.
        for (uint32_t i = 0; i < values.live; ++i) columns.append(values.at(i));
        columns.publish(v, true);
        replace_index(k, h, b);
    }
    void replace(void* k, void* v, void* h, void* b) noexcept {
        scpp_ir::buffer_replace(values.layout, *static_cast<scpp_ir::buffer_header*>(v), values);
        replace_index(k, h, b);
    }
private:
    void replace_index(void* k, void* h, void* b) noexcept {
        auto transfer = [](void* dest, auto& src) {
            scpp_ir::buffer_replace(src.layout, *static_cast<scpp_ir::buffer_header*>(dest), src);
        };
        transfer(k, keys);
        transfer(h, hashes);
        transfer(b, buckets);
    }
};
}

namespace scpp::sdk_detail {
// An implicit list key is the dense position. A keyed input retains its source order.
template<class Key> class keyed_strings {
    const scpp_ir::buffer_header* keys;
    string_list items;
public:
    keyed_strings(const void* names, const void* values)
        : keys(static_cast<const scpp_ir::buffer_header*>(names)), items(values) {
        if (keys && keys->live != items.size()) scpp_ir::buffer_failure(1);
        if (!keys && !std::is_same_v<Key,int64>) scpp_ir::buffer_failure(1);
    }
    int64 iteration_limit() const noexcept { return items.size(); }
    bool iteration_next(int64& position, int64 stop, Key& key, string& value) const {
        if (position >= stop) return false;
        value = items.at(position);
        if (keys) key = *reinterpret_cast<const Key*>(keys->data + position * sizeof(Key));
        else if constexpr (std::is_same_v<Key,int64>) key = position;
        ++position;
        return true;
    }
};
}
