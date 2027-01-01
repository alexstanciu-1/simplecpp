#ifndef SCPP_PRIVATE_GENERIC_TABLE_HPP
#define SCPP_PRIVATE_GENERIC_TABLE_HPP

// Private table_provider::OPS order. Keys and values retain their published native representation.
namespace scpp_generic {
enum operation { count, empty, has, read, put, remove, limit, next, snapshot, lookup, checked_slot };

template<class Table, class Key = decltype(Table::keyed_entry::key),
         class Value = decltype(Table::keyed_entry::value), bool application = false, class StoredKey = Key,
         class StoredValue = Value, bool bytes = false>
inline void* table_operation(int64_t op, const void* raw, int64_t index,
                             const void* k, const void* input, void* output) {
    auto& t = *static_cast<Table*>(const_cast<void*>(raw));
    auto key = [k]() -> decltype(auto) {
        if constexpr (__is_same(Key, StoredKey)) return *static_cast<const Key*>(k);
        else return StoredKey(*static_cast<const Key*>(k));
    };
    // The native tagged word and the lowered carrier have different C++ types.
    // Copy their common representation without aliasing either through the other.
    constexpr bool tagged = requires { Value::tagged_word; };
    auto* word = static_cast<int64_t*>(output);
    switch (op) {
    case count: *word = t.size(); break;
    case empty: *word = t.size() == 0; break;
    case has: *word = t.has(key()); break;
    case checked_slot:
        if constexpr (application && bytes) return t.checked_slot(key()).data;
        else if constexpr (application && __is_same(Value, StoredValue)) return &t.checked_slot(key());
        else __builtin_trap();
    case read:
        if constexpr (tagged) __builtin_memcpy(output, &t.at(key()), sizeof(Value));
        else if constexpr (bytes) __builtin_memcpy(output, t.at(key()).data, sizeof(Value));
        else if constexpr (!__is_same(Value, StoredValue)) {
            const auto& selected = t.at(key());
            publish_hash_value(::new (output) Value{}, selected);
        } else ::new (output) Value(t.at(key()));
        break;
    case lookup: {
        if constexpr (application) {
            Value value{};
            if (!t.probe(key(), &value)) return nullptr;
            if constexpr (tagged) return __builtin_memcpy(output, &value, sizeof(Value));
            if constexpr (!__is_same(Value, StoredValue)) if (!value) return nullptr;
            return ::new (output) Value(static_cast<Value&&>(value));
        } else {
            auto value = t.find(key());
            if (!value.has_value()) return nullptr;
            return ::new (output) Value(static_cast<Value&&>(value.checked_ref()));
        }
    }
    case put:
        if constexpr (tagged) {
            Value value;
            __builtin_memcpy(&value, input, sizeof(Value));
            t.set(key(), value);
        } else if constexpr (bytes) t.set_record(key(), input, sizeof(Value), nullptr);
        else t.set(key(), StoredValue(*static_cast<const Value*>(input)));
        break;
    case remove: *word = t.remove(key()); break;
    case limit: *word = t.iteration_limit(); break;
    case snapshot: {
        auto& pos = *static_cast<int64_t*>(const_cast<void*>(k));
        auto& ready = *static_cast<int64_t*>(const_cast<void*>(input));
        Value value{};
        if constexpr (application) ready = t.advance(pos, index, static_cast<Key*>(nullptr), &value);
        else ready = t.iteration_next(pos, index, value);
        if (ready) {
            if constexpr (tagged) __builtin_memcpy(output, &value, sizeof(Value));
            else ::new (output) Value(static_cast<Value&&>(value));
        }
        break;
    }
    case next: {
        auto& pos = *static_cast<int64_t*>(const_cast<void*>(k));
        Key selected{};
        Value* slot;
        if constexpr (application) {
            *word = t.select(pos, index, input ? &selected : nullptr);
            if (!*word) return nullptr;
            if constexpr (bytes) slot = reinterpret_cast<Value*>(t.current(pos).data);
            else if constexpr (!__is_same(Value, StoredValue)) slot = &t.current(pos).control;
            else slot = &t.current(pos);
        } else {
            *word = t.iteration_next_key(pos, index, selected);
            slot = *word ? &t.iteration_reference(pos) : nullptr;
        }
        if (slot && input) ::new (const_cast<void*>(input)) Key(static_cast<Key&&>(selected));
        return slot;
    }
    default: __builtin_trap();
    }
    return nullptr;
}

}
#endif
