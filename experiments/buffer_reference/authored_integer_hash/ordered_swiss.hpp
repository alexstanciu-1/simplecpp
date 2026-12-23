#pragma once

#include <absl/container/flat_hash_map.h>
#include <absl/container/internal/hashtable_debug.h>

#include <cstddef>
#include <cstdint>
#include <type_traits>
#include <utility>
#include <vector>

// Match SCPP's physical ordering and deletion holes using Abseil as the index.
template<class Key, class Value>
class ordered_swiss_hash {
    using entry = std::pair<Key, Value>;
    static_assert(std::is_trivially_destructible_v<entry>);
    absl::flat_hash_map<Key, std::size_t> index;
    std::vector<entry> entries;
    std::vector<unsigned char> live;

public:
    void reserve(std::int64_t count) {
        const auto expected = static_cast<std::size_t>(count);
        const auto additional = expected > index.size() ? expected - index.size() : 0;
        index.reserve(expected);
        entries.reserve(entries.size() + additional);
        live.reserve(live.size() + additional);
    }
    void put(const Key& key, Value value) {
        const auto [hit, inserted] = index.try_emplace(key, entries.size());
        if (!inserted) {
            entries[hit->second].second = std::move(value);
            return;
        }
        try {
            entries.emplace_back(key, std::move(value));
            try {
                live.push_back(1);
            } catch (...) {
                entries.pop_back();
                throw;
            }
        } catch (...) {
            index.erase(hit);
            throw;
        }
    }
    Value find_or(const Key& key, Value missing) const {
        const auto hit = index.find(key);
        return hit == index.end() ? missing : entries[hit->second].second;
    }
    bool erase(const Key& key) {
        const auto hit = index.find(key);
        if (hit == index.end()) return false;
        live[hit->second] = 0;
        index.erase(hit);
        return true;
    }
    std::int64_t size() const { return static_cast<std::int64_t>(index.size()); }
    void visit(auto&& accept) const {
        for (std::size_t i = 0; i < entries.size(); ++i) {
            if (live[i]) accept(entries[i].first, entries[i].second);
        }
    }
    std::size_t allocated_bytes() const {
        return absl::container_internal::AllocatedByteSize(index) + sizeof(entry) * entries.capacity()
            + live.capacity();
    }
};

using ordered_swiss = ordered_swiss_hash<std::int64_t, std::int64_t>;
