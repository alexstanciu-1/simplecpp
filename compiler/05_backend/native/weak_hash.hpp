#ifndef SCPP_IR_WEAK_HASH_HPP
#define SCPP_IR_WEAK_HASH_HPP
#include <scpp/detail/weak_identity_table.hpp>

namespace scpp_ir {

// A stored observer keeps the control block available after the payload expires.
struct hash_observer {
    scpp::application_control* control;

    explicit hash_observer(scpp::application_control* value) noexcept : control(value) {
        if (control) control->retain_weak();
    }
    hash_observer(const hash_observer& other) noexcept : hash_observer(other.control) {}
    hash_observer(hash_observer&& other) noexcept : control(other.control) { other.control = nullptr; }
    hash_observer& operator=(hash_observer&& other) noexcept {
        if (this == &other) return *this;
        if (control) control->release_weak();
        control = other.control;
        other.control = nullptr;
        return *this;
    }
    ~hash_observer() { if (control) control->release_weak(); }

    bool live() const noexcept { return control && control->count; }

    void publish(scpp::application_control*& out) const noexcept {
        auto* old = out;
        out = control;
        if (out) out->retain_weak();
        if (old) old->release_weak();
    }
};

// Both types keep the same slots. The live view locks on arrival and removes
// expired hits only for operations with writable receiver metadata.
template<class Key, class Policy, bool Live>
class weak_table final : public application_hash<Key, hash_observer, Policy> {
    using base = application_hash<Key, hash_observer, Policy>;
    using control = scpp::application_control;
    using base::table;
public:
    using key_type = std::conditional_t<std::is_same_v<Key, strong_key>, control*, Key>;

    void set(Key key, control* value) { base::set(static_cast<Key&&>(key), hash_observer(value)); }

    bool stored_has(const Key& key) const { return base::has(key); }
    bool has(const Key& key) const {
        if constexpr (!Live) return stored_has(key);
        const auto* observer = table ? table->find(key) : nullptr;
        return observer && observer->live();
    }

    int64_t size() const {
        if constexpr (!Live) return base::size();
        int64_t count = 0;
        if (table) for (size_t i = 0; i < table->used; ++i) {
            if (table->live[i] && table->at_slot(i).value.live()) ++count;
        }
        return count;
    }

    void read_value(const Key& key, control*& out) const { base::at(key).publish(out); }

    void lock_entry(const Key& key, control*& out) requires Live {
        if (!table) { publish_hash_key(out, strong_key(nullptr)); return; }
        const auto hit = table->locate(key);
        if (hit.position == UINT32_MAX) { publish_hash_key(out, strong_key(nullptr)); return; }
        const auto& observer = table->at_slot(hit.position).value;
        strong_key owner(observer.live() ? observer.control : nullptr);
        if (!owner.control) table->erase(hit);
        publish_hash_key(out, owner);
    }

    int64_t prune_expired() requires Live {
        int64_t removed = 0;
        if (table) for (size_t i = 0; i < table->used; ++i) {
            if (!table->live[i]) continue;
            const auto& entry = table->at_slot(i);
            if (!entry.value.live()) {
                table->remove(entry.key);
                ++removed;
            }
        }
        return removed;
    }

    bool select(int64_t& position, int64_t limit, key_type* key) const {
        if constexpr (!Live) return base::select(position, limit, key);
        if (position < 0 || limit < 0) scpp::detail::collection_bounds("iteration_bounds");
        while (table) {
            const auto* entry = table->iteration_select(position, limit);
            if (!entry) break;
            ++position;
            if (!entry->value.live()) continue;
            if (key) publish_hash_key(*key, entry->key);
            return true;
        }
        return false;
    }

    bool advance(int64_t& position, int64_t limit, key_type* key, control** out) const {
        if (position < 0 || limit < 0) scpp::detail::collection_bounds("iteration_bounds");
        while (table) {
            const auto* entry = table->iteration_select(position, limit);
            if (!entry) break;
            ++position;
            if constexpr (Live) {
                if (!entry->value.live()) continue;
                strong_key owner(entry->value.control);
                if (key) publish_hash_key(*key, entry->key);
                publish_hash_key(*out, owner);
            } else {
                hash_observer observer(entry->value);
                if (key) publish_hash_key(*key, entry->key);
                observer.publish(*out);
            }
            return true;
        }
        return false;
    }
};

template<class Key, class Policy, bool Live>
void require_absent(const weak_table<Key, Policy, Live>& table, const Key& key) {
    if (table.stored_has(key)) scpp::detail::collection_invalid("duplicate_initializer_key");
}

struct weak_identity_handles {
    static auto identity(const hash_observer& key) noexcept { return key.control; }
    static bool live(const hash_observer& key) noexcept { return key.live(); }
    static bool present(const strong_key& owner) noexcept { return owner.control != nullptr; }
    static hash_observer observe(const strong_key& owner) noexcept { return hash_observer(owner.control); }
    static strong_key lock(const hash_observer& key) noexcept { return strong_key(key.live() ? key.control : nullptr); }
};

using weak_identity_flags = scpp::detail::weak_identity_table<strong_key, hash_observer, int64_t, weak_identity_handles>;
using weak_identity_owners = scpp::detail::weak_identity_table<strong_key, hash_observer, strong_key, weak_identity_handles>;

using hash_identity_cursor = std::unique_ptr<scpp::detail::weak_identity_cursor<hash_observer>>;

template<class Map>
hash_identity_cursor open_identity_cursor(const Map& map) {
    return std::make_unique<typename Map::cursor>(map.begin_live());
}

template<class Map, class Slot>
bool next_identity(const Map& map, hash_identity_cursor& cursor, Slot& out, scpp::application_control** key) {
    strong_key owner;
    using value_type = decltype(std::declval<Map&>().get(owner));
    value_type value{};
    if (!map.next(*cursor, value, key ? &owner : nullptr)) return false;
    if (key) publish_hash_key(*key, owner);
    if constexpr (std::is_same_v<value_type, strong_key>) publish_hash_key(out, value);
    else out = value;
    return true;
}

using hash_weak_string = weak_table<scpp::string, string_identity, false>;
using integer_observer_table = application_hash<int64_t, hash_weak_string, integer_identity>;
using string_observer_table = application_hash<scpp::string, hash_weak_string, string_identity>;
using hash_weak_owner = weak_table<strong_key, owner_identity, false>;
using hash_live_weak_owner = weak_table<strong_key, owner_identity, true>;
using hash_weak_integer = weak_table<int64_t, integer_identity, false>;
using hash_live_weak_string = weak_table<scpp::string, string_identity, true>;
using hash_live_weak_integer = weak_table<int64_t, integer_identity, true>;

}

#endif
