#ifndef SCPP_IR_APPLICATION_HASH_HPP
#define SCPP_IR_APPLICATION_HASH_HPP
#include <scpp/detail/hash_storage.hpp>
#include <scpp/owner_access.hpp>
#include <scpp/vectors.hpp>
#include <scpp/carriers.hpp>
#include <scpp/hashes.hpp>

#include <optional>

namespace scpp_ir {
struct strong_key {
    scpp::application_control* control;
    strong_key() noexcept : control(nullptr) {}
    explicit strong_key(scpp::application_control* value) noexcept : control(value) {
        if (control) control->retain_strong();
    }
    strong_key(const strong_key& other) noexcept : strong_key(other.control) {}
    strong_key(strong_key&& other) noexcept : control(other.control) { other.control = nullptr; }
    strong_key& operator=(strong_key&& other) noexcept {
        auto* previous = control;
        control = other.control;
        other.control = nullptr;
        if (previous) previous->release_strong();
        return *this;
    }
    ~strong_key() { if (control) control->release_strong(); }
};
struct owner_identity {
    static uint64_t hash_key(const strong_key& key) noexcept { return scpp::detail::hash_pointer(key.control); }
    static bool equal_key(const strong_key& a, const strong_key& b) noexcept { return a.control == b.control; }
};
struct integer_identity {
    static uint64_t hash_key(int64_t key) noexcept { return scpp::detail::hash_integer(key); }
    static bool equal_key(int64_t a, int64_t b) noexcept { return a == b; }
};

// A byte snapshot becomes an authored value when moved into an entry.
struct record_bytes {
    using destructor = void (*)(const void*) noexcept;
    size_t width;
    unsigned char* data;
    destructor drop;
    bool armed = false;
    record_bytes(const void* src, size_t size, destructor cleanup = nullptr)
        : width(size), data(new unsigned char[sizeof(size_t) + size] + sizeof(size_t)), drop(cleanup) {
        ::new (scpp::detail::collection_slot{data - sizeof(size_t)}) size_t(1);
        __builtin_memcpy(data, src, width);
    }
    record_bytes(const record_bytes& other) : record_bytes(other.data, other.width, other.drop) { armed = other.armed; }
    record_bytes(record_bytes&& other) noexcept : width(other.width), data(other.data), drop(other.drop), armed(true) {
        ++references();
        other.armed = false;
    }
    record_bytes& operator=(record_bytes&& other) noexcept {
        __builtin_memmove(data, other.data, width);
        return *this;
    }
    ~record_bytes() {
        if (armed && drop) drop(data);
        if (!--references()) delete[] (data - sizeof(size_t));
    }
private:
    size_t& references() const noexcept { return *reinterpret_cast<size_t*>(data - sizeof(size_t)); }
};

inline void publish_hash_key(scpp::string& key, const scpp::string& selected) { key = selected; }
inline void publish_hash_key(int64_t& key, const int64_t selected) noexcept { key = selected; }
inline void publish_hash_key(scpp::application_control*& key, const strong_key& selected) noexcept {
    auto* previous = key;
    key = selected.control;
    if (key) key->retain_strong();
    if (previous) previous->release_strong();
}
inline void publish_hash_value(scpp::application_control** out, const strong_key& selected) noexcept {
    publish_hash_key(*out, selected);
}
inline void publish_hash_value(void* out, const record_bytes& value) noexcept {
    __builtin_memcpy(out, value.data, value.width);
}
template<class V> void publish_hash_value(V* out, V& value) {
    *out = static_cast<V&&>(value);
}

template<auto First, auto... Rest>
struct member_path {
    template<class Row> decltype(auto) operator()(Row& row) const noexcept {
        if constexpr (sizeof...(Rest) == 0) return (row.*First);
        else return member_path<Rest...>{}(row.*First);
    }
};

// Moving into an entry arms the destination and releases the previous
// wrapper without authored teardown. Overwrite keeps the destination armed.
template<class Record, void (*Drop)(const void*) noexcept, auto... Owners>
struct stored_record : Record {
    static constexpr bool has_shared_fields = sizeof...(Owners) != 0;
    bool armed;
    using payload_type = Record;
    stored_record(const Record& value, bool live = true) : Record(value), armed(live) {
        (retain(Owners(*this)), ...);
    }
    stored_record(const stored_record& other) : stored_record(static_cast<const Record&>(other)) {}
    stored_record(stored_record&& other) noexcept : Record(static_cast<Record&&>(other)), armed(true) {
        ((Owners(other) = nullptr), ...);
        other.armed = false;
    }
    stored_record& operator=(stored_record&& other) noexcept {
        if (this != &other) other.transfer_into(*this);
        return *this;
    }
    ~stored_record() {
        if constexpr (Drop != nullptr) if (armed) Drop(static_cast<const Record*>(this));
        release_fields(*this);
    }
    // The destination is an initialized lexical row with its own member guards.
    void transfer_into(Record& dst) noexcept {
        scpp::application_control* old[]{nullptr, Owners(dst)...};
        dst = static_cast<Record&&>(*this);
        ((Owners(*this) = nullptr), ...);
        for (auto held : old) if (held) held->release_strong();
    }

private:
    static void retain(scpp::application_control* p) noexcept { if (p) p->retain_strong(); }
    template<size_t N> static void release_reverse(scpp::application_control* (&held)[N]) noexcept {
        for (size_t i = N; i > 1; --i) if (held[i - 1]) held[i - 1]->release_strong();
    }
    static void release_fields(Record& row) noexcept {
        scpp::application_control* held[]{nullptr, Owners(row)...};
        release_reverse(held);
    }
};

template<class K, class V, class Policy>
class application_hash {
protected:
    using table_type = scpp::detail::hash_table<K, V, Policy>;
    table_type* table = nullptr;
public:
    application_hash() noexcept = default;
    application_hash(const application_hash& other) : table(other.table ? new table_type(*other.table) : nullptr) {}
    application_hash& operator=(const application_hash& other) {
        if (this != &other) {
            application_hash copy(other);
            take(copy);
        }
        return *this;
    }
    application_hash(application_hash&& other) noexcept : table(other.table) { other.table = nullptr; }
    application_hash& operator=(application_hash&& other) noexcept {
        take(other);
        return *this;
    }
    ~application_hash() { delete table; }
    void reserve(int64_t count) {
        if (count < 0 || static_cast<uint64_t>(count) > UINT32_MAX / 2)
            scpp::detail::collection_length("hash_reserve_size_limit");
        if (count == 0) return;
        if (!table) table = new table_type();
        table->reserve_entries(count);
    }
    void take(application_hash& other) noexcept {
        auto* previous = table;
        table = other.table;
        other.table = previous;
    }
    // Publish the replacement with an empty source and release the old table here.
    void move_replace(application_hash& other) noexcept {
        if (this == &other) return;
        auto* previous = table;
        table = other.table;
        other.table = nullptr;
        delete previous;
    }
    void insert_record(K key, const void* src, size_t width, record_bytes::destructor drop) {
        record_bytes input(src, width, drop);
        table->insert_new(static_cast<K&&>(key), static_cast<V&&>(input));
    }
    void set_record(K key, const void* src, size_t width, record_bytes::destructor drop) {
        if (!table) table = new table_type();
        table->set(static_cast<K&&>(key), record_bytes(src, width, drop));
    }
    template<class Record> void insert_value(K key, const Record& value) {
        V input(value, false);
        table->insert_new(static_cast<K&&>(key), static_cast<V&&>(input));
    }
    template<class Record> void set_value(K key, const Record& value) {
        if (!table) table = new table_type();
        table->set(static_cast<K&&>(key), V(value, false));
    }
    template<class Optional> void set_optional_value(K key, Optional& value) {
        if (!table) table = new table_type();
        table->set(static_cast<K&&>(key), V::stage_hash_entry(value));
    }
    void set(K key, V value) {
        if (!table) table = new table_type();
        table->set(static_cast<K&&>(key), static_cast<V&&>(value));
    }
    void append(V value) requires __is_same(K, int64_t) {
        int64_t maximum = -1;
        if (table) {
            for (size_t i = 0; i < table->used; ++i) {
                if (table->live[i] && table->at_slot(i).key > maximum) maximum = table->at_slot(i).key;
            }
        }
        if (maximum == INT64_MAX) scpp::detail::collection_overflow("hash_append_key_overflow");
        set(maximum + 1, static_cast<V&&>(value));
    }
    const V& at(const K& key) const {
        if (table) if (const V* found = table->find(key)) return *found;
        scpp::detail::collection_bounds("hash_missing_key");
    }
    template<class Row> void read_value(const K& key, Row& out) const {
        if constexpr (requires { typename V::payload_type; }) {
            if constexpr (V::has_shared_fields) {
                V staged(at(key), false);
                staged.transfer_into(out);
                return;
            }
        }
        out = at(key);
    }
    template<class Row> bool probe(const K& key, Row* out) const {
        const auto* found = table ? table->find(key) : nullptr;
        if (!found) return false;
        if constexpr (__is_same(Row, V)) *out = *found;
        else publish_hash_value(out, *found);
        return true;
    }
    V& checked_slot(const K& key) { return const_cast<V&>(at(key)); }
    const unsigned char* mt_live() const noexcept { return table ? table->live : nullptr; }
    const void* mt_field(int64_t position, bool key) const noexcept requires (__is_same(V, record_bytes)) {
        const auto& entry = table->at_slot(position);
        return key ? static_cast<const void*>(&entry.key) : entry.value.data;
    }
    int64_t iteration_limit() const { return table ? table->physical_size() : 0; }
    template<class KeyOut, class ValueOut>
    bool advance(int64_t& pos, int64_t limit, KeyOut* key, ValueOut* out) const {
        if (pos < 0 || limit < 0) scpp::detail::collection_bounds("iteration_bounds");
        auto index = pos;
        const auto* entry = table ? table->iteration_select(index, limit) : nullptr;
        if (!entry) { pos = index; return false; }
        if constexpr (__is_same(V, record_bytes)) {
            publish_hash_value(out, entry->value);
            if (key) publish_hash_key(*key, entry->key);
        } else if constexpr (requires { typename V::payload_type; }) {
            V selected(entry->value, false);
            if (key) publish_hash_key(*key, entry->key);
            selected.transfer_into(*out);
        } else if constexpr (requires { entry->value.iteration_snapshot(); }) {
            auto selected = entry->value.iteration_snapshot();
            if (key) publish_hash_key(*key, entry->key);
            V::publish_iteration(*out, selected);
        } else {
            auto selected = entry->value;
            if (key) publish_hash_key(*key, entry->key);
            publish_hash_value(out, selected);
        }
        pos = index + 1;
        return true;
    }
    template<class KeyOut>
    bool select(int64_t& pos, int64_t limit, KeyOut* key) const {
        if (pos < 0 || limit < 0) scpp::detail::collection_bounds("iteration_bounds");
        const auto* entry = table ? table->iteration_select(pos, limit) : nullptr;
        if (!entry) return false;
        if (key) publish_hash_key(*key, entry->key);
        ++pos;
        return true;
    }
    V& current(int64_t pos) { return table_type::iteration_reference(table, pos); }
    bool has(const K& key) const { return table && table->find(key); }
    // Test nullable entry presence without copying its payload.
    bool has_value(const K& key) const noexcept requires requires (const V& value) { value.has_value(); } {
        const auto* found = table ? table->find(key) : nullptr;
        return found && found->has_value();
    }
    bool remove(const K& key) { return table && table->remove(key); }
    int64_t size() const { return table ? table->size() : 0; }
};
template<class Table, class Key>
void require_absent(const Table& table, const Key& key) {
    if (table.has(key)) scpp::detail::collection_invalid("duplicate_initializer_key");
}
struct string_identity {
    static uint64_t hash_key(const scpp::string& key) noexcept { return scpp::detail::hash_string_bytes(key.data(), key.size()); }
    static bool equal_key(const scpp::string& a, const scpp::string& b) noexcept { return scpp::detail::hash_string_equal(a, b); }
};
using integer_owner_hash = application_hash<int64_t, strong_key, integer_identity>;
using callable_hash = application_hash<scpp::string, strong_key, string_identity>;
using string_text_table = application_hash<scpp::string, scpp::hash_string_string, string_identity>;
using optional_text_hash = application_hash<scpp::string, scpp::nullable_string, string_identity>;
using integer_optional_text_hash = application_hash<int64_t, scpp::nullable_string, integer_identity>;
// Matches the two-word lowered scalar carrier. The payload is transported as bits.
struct optional_word {
    int64_t present, payload;
    bool has_value() const noexcept { return present != 0; }
};
static_assert(sizeof(optional_word) == 16 && alignof(optional_word) == 8);
template<class T> void publish_hash_value(T* out, const optional_word& value) noexcept {
    *out = {value.present, value.payload};
}
using optional_word_hash = application_hash<int64_t, optional_word, integer_identity>;
using string_optional_word_hash = application_hash<scpp::string, optional_word, string_identity>;
using optional_text_table = application_hash<scpp::string, optional_text_hash, string_identity>;
using string_integer_owner_table = application_hash<scpp::string, integer_owner_hash, string_identity>;
using integer_grouped_owner_table = application_hash<int64_t, string_integer_owner_table, integer_identity>;
using integer_name_owner_table = application_hash<int64_t, callable_hash, integer_identity>;
using integer_flag_table = application_hash<int64_t, scpp::hash_int64_string, integer_identity>;
using optional_owner_hash = std::optional<callable_hash>;
using string_owner_table = application_hash<scpp::string, callable_hash, string_identity>;
using identity_owner_hash = application_hash<strong_key, strong_key, owner_identity>;
using owner_hash = application_hash<strong_key, int64_t, owner_identity>;
struct sequence;
using integer_sequence_hash = application_hash<int64_t, sequence, integer_identity>;
using string_sequence_hash = application_hash<scpp::string, sequence, string_identity>;
using string_text_vector_hash = application_hash<scpp::string, scpp::vector_string, string_identity>;
using string_vector_hash = application_hash<scpp::string, scpp::vector_int64, string_identity>;
using string_keyed_hash_table = application_hash<scpp::string, scpp::hash_int64_string, string_identity>;
using integer_keyed_hash_table = application_hash<scpp::string, scpp::hash_int64_int64, string_identity>;
using string_integer_table_map = application_hash<scpp::string, integer_keyed_hash_table, string_identity>;
using string_vector_table = application_hash<scpp::string, string_vector_hash, string_identity>;
using vector_hash = application_hash<int64_t, scpp::vector_int64, integer_identity>;
using nested_hash = application_hash<int64_t, scpp::hash_int64_int64, integer_identity>;
using string_record_hash = application_hash<scpp::string, record_bytes, string_identity>;
using record_hash = application_hash<int64_t, record_bytes, integer_identity>;
}
#endif
