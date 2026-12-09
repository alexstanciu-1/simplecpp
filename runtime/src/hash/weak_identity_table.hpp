#pragma once
#include "hash_storage.hpp"
#include <memory>
#include <vector>

namespace scpp::detail {
template<class Observer>
struct weak_identity_cursor {
    ::std::vector<Observer> keys;
    ::size_t pos{};
};

template<class Key, class Observer, class Value, class Handles>
class weak_identity_table {
    struct policy {
        static ::uint64_t hash_key(const Observer& key) noexcept { return ::scpp::detail::hash_pointer(Handles::identity(key)); }
        static bool equal_key(const Observer& a, const Observer& b) noexcept { return Handles::identity(a) == Handles::identity(b); }
    };
    using table = ::scpp::detail::hash_table<Observer, Value, policy>;
    struct storage : table { ::size_t sweep{}; };
    ::std::unique_ptr<storage> data;

    // Release the value only after its entry is unlinked, including when its destructor re-enters.
    bool erase(const Observer& key) {
        if (!data) return false;
        const auto hit = data->locate(key);
        if (hit.position == UINT32_MAX) return false;
        [[maybe_unused]] auto released = static_cast<Value&&>(data->at_slot(hit.position).value);
        data->erase(hit);
        return true;
    }
    void sweep_step() {
        for (int i = 0; i < 2 && data && data->used; ++i) {
            if (data->sweep >= data->used) data->sweep = 0;
            const auto pos = data->sweep++;
            if (data->live[pos] && !Handles::live(data->at_slot(pos).key)) erase(data->at_slot(pos).key);
        }
    }
public:
    weak_identity_table() = default;
    weak_identity_table(const weak_identity_table& other) : data(other.data ? ::std::make_unique<storage>(*other.data) : nullptr) {}
    weak_identity_table(weak_identity_table&&) noexcept = default;
    weak_identity_table& operator=(weak_identity_table other) noexcept { data.swap(other.data); return *this; }

    void put(Key key, Value value) {
        sweep_step();
        if (!data) data = ::std::make_unique<storage>();
        if (data->used >= 64 && data->used / 2 >= data->size()) {
            auto compact = ::std::make_unique<storage>();
            for (::size_t i = 0; i < data->used; ++i) if (data->live[i]) {
                const auto& item = data->at_slot(i);
                compact->set(item.key, item.value);
            }
            data.swap(compact);
        }
        data->set(Handles::observe(key), static_cast<Value&&>(value));
    }
    Value get(Key key) {
        sweep_step();
        const auto* found = data ? data->find(Handles::observe(key)) : nullptr;
        return found ? *found : Value{};
    }
    bool has(Key key) {
        sweep_step();
        return data && data->find(Handles::observe(key));
    }
    bool remove(Key key) { return erase(Handles::observe(key)); }
    ::int64_t prune_expired() {
        ::int64_t removed = 0;
        for (::size_t i = 0; data && i < data->used; ++i) {
            if (data->live[i] && !Handles::live(data->at_slot(i).key)) removed += erase(data->at_slot(i).key);
        }
        return removed;
    }

    // Snapshot weak keys in insertion order. Mutation cannot invalidate traversal storage.
    using cursor = weak_identity_cursor<Observer>;
    cursor begin_live() const {
        cursor result;
        if (data) {
            result.keys.reserve(data->size());
            for (::size_t i = 0; i < data->used; ++i)
                if (data->live[i]) result.keys.emplace_back(data->at_slot(i).key);
        }
        return result;
    }
    bool next(cursor& iter, Value& value, Key* key) const {
        while (iter.pos < iter.keys.size()) {
            const auto& weak = iter.keys[iter.pos++];
            auto owner = Handles::lock(weak);
            const auto* found = Handles::present(owner) && data ? data->find(weak) : nullptr;
            if (!found) continue;
            auto selected = *found;
            if (key) *key = static_cast<Key&&>(owner);
            value = static_cast<Value&&>(selected);
            return true;
        }
        return false;
    }
};
}
