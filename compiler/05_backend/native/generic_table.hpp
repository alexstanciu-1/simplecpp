#ifndef SCPP_PRIVATE_GENERIC_TABLE_HPP
#define SCPP_PRIVATE_GENERIC_TABLE_HPP

// Private table_provider::OPS order. Keys and values retain their published native representation.
namespace scpp_generic {
enum operation { count, empty, has, read, put, remove, limit, next, snapshot };

template<class Table, class Key = decltype(Table::keyed_entry::key),
         class Value = decltype(Table::keyed_entry::value), bool application = false, class StoredKey = Key>
inline void* table_operation(int64_t op, const void* raw, int64_t index,
                             const void* k, const void* input, void* output) {
    auto& t = *static_cast<Table*>(const_cast<void*>(raw));
    auto key = [k]() -> decltype(auto) {
        if constexpr (__is_same(Key, StoredKey)) return *static_cast<const Key*>(k);
        else return StoredKey(*static_cast<const Key*>(k));
    };
    auto* word = static_cast<int64_t*>(output);
    switch (op) {
    case count: *word = t.size(); break;
    case empty: *word = t.size() == 0; break;
    case has: *word = t.has(key()); break;
    case read: ::new (output) Value(t.at(key())); break;
    case put: t.set(key(), *static_cast<const Value*>(input)); break;
    case remove: *word = t.remove(key()); break;
    case limit: *word = t.iteration_limit(); break;
    case snapshot: {
        auto& pos = *static_cast<int64_t*>(const_cast<void*>(k));
        auto& ready = *static_cast<int64_t*>(const_cast<void*>(input));
        Value value{};
        if constexpr (application) ready = t.advance(pos, index, static_cast<Key*>(nullptr), &value);
        else ready = t.iteration_next(pos, index, value);
        if (ready) ::new (output) Value(static_cast<Value&&>(value));
        break;
    }
    case next: {
        auto& pos = *static_cast<int64_t*>(const_cast<void*>(k));
        Key selected{};
        Value* slot;
        if constexpr (application) {
            *word = t.select(pos, index, input ? &selected : nullptr);
            slot = *word ? &t.current(pos) : nullptr;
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
