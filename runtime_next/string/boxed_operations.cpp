#include <scpp/boxed.hpp>
#include <scpp/carriers.hpp>
#include <scpp/output.hpp>
#include <bit>
#include <cstdint>
#include <stdexcept>
#include <type_traits>
#include <vector>

namespace {
using namespace scpp;

// Match the application constant table. Zero kind selects a previously evaluated snapshot.
struct literal_entry {
    const char* text_key;
    int64 key;
    int64 kind;
    const char* text;
    int64 payload;
};
static_assert(sizeof(literal_entry) == 40 && alignof(literal_entry) == 8);

constexpr int64 mask(boxed_kind kind) { return int64{1} << static_cast<unsigned>(kind); }

template<class Box>
Box literal(const literal_entry& e, const Box* const* args) {
    switch (e.kind) {
    case 0: return *args[e.payload];
    case mask(boxed_kind::null): return {};
    case mask(boxed_kind::container): return Box::container();
    case mask(boxed_kind::boolean): return Box::from_boolean(e.payload != 0);
    case mask(boxed_kind::integer): return Box::from_integer(e.payload);
    case mask(boxed_kind::floating): return Box::from_floating(std::bit_cast<double>(e.payload));
    case mask(boxed_kind::string): return Box::from_string(string{e.text, e.payload});
    default: throw std::logic_error("Invalid boxed literal kind");
    }
}

template<class Box>
void initialize(Box& out, const literal_entry* rows, int64 count, const Box* const* args) {
    std::vector<typename Box::keyed_entry> entries;
    entries.reserve(count);
    for (int64 i = 0; i < count; ++i) {
        const auto& row = rows[i];
        auto key = row.text_key ? boxed_key(string{row.text_key, row.key}) : boxed_text_key{boxed_key(row.key), {}};
        entries.push_back({std::move(key), literal(row, args)});
    }
    out = Box::from_entries(entries.data(), count);
}

// Only the key expressions have run at this point. Normalize each key as its path segment is reached.
struct path_key {
    const string* text;
    int64 index;
    boxed_text_key get() const {
        return text ? boxed_key(*text) : boxed_text_key{boxed_key(index), {}};
    }
};
static_assert(sizeof(path_key) == 16 && alignof(path_key) == 8);

template<class Box>
void path(Box& root, const path_key* keys, int64 depth, const path_key* leaf, const Box* value,
          int64* present, Box* read, bool require_leaf) {
    std::vector<Box> parents;
    parents.reserve(depth);
    auto* target = &root;
    if (depth) target->source_check_container();
    for (int64 i = 0; i < depth; ++i) {
        parents.push_back(target->source_require(keys[i].get()));
        target = &parents.back();
        target->source_check_container();
    }
    if (present) {
        if constexpr (std::is_same_v<Box, mixed>) {
            if (target->kind() == boxed_kind::null) { *present = 0; return; }
        }
        target->source_check_container();
        *present = target->source_read(leaf->get()).kind() != boxed_kind::null;
        return;
    }
    if (read) { *read = target->source_require(leaf->get()); return; }
    if (require_leaf) (void)target->source_require(leaf->get());
    if (leaf) target->source_set(leaf->get(), *value);
    else target->append(*value);
    if constexpr (std::is_same_v<Box, mixed>) {
        for (int64 i = depth; i > 0; --i) {
            auto& parent = i == 1 ? root : parents[i - 2];
            parent.source_set(keys[i - 1].get(), parents[i - 1]);
        }
    }
}

template<class Box>
void output(const Box& input) {
    switch (input.kind()) {
    case boxed_kind::null: echo_null(nullptr); break;
    case boxed_kind::boolean: echo_php_bool(input.get_boolean()); break;
    case boxed_kind::integer: echo_int(input.get_integer()); break;
    case boxed_kind::floating: echo_float(input.get_floating()); break;
    case boxed_kind::string: echo_string(input.get_string()); break;
    case boxed_kind::tuple:
    case boxed_kind::container:
        if constexpr (std::is_same_v<Box, mixed>) echo_bytes("Array", 5);
        else echo_bytes("Object", 6);
        break;
    }
}

template<class Box>
void advance(int64& ok, const Box& source, int64& position, int64 limit, Box& value, mixed* key) {
    if (!key) { ok = source.iteration_next(position, limit, value); return; }
    int64 index{};
    string text;
    ok = source.iteration_next(position, limit, index, text, value);
    if (ok) *key = index < 0 ? mixed::from_string(text) : mixed::from_integer(index);
}
}

#define SCPP_BOX_API(T) \
void scpp_box_##T##_initialize(T& out, const literal_entry* rows, int64 count, const T* const* args) { initialize(out, rows, count, args); } \
void scpp_box_##T##_path(T& root, const path_key* keys, int64 depth, const path_key* leaf, const T* value, int64* present, T* read, int64 check) { \
    path(root, keys, depth, leaf, value, present, read, check != 0); \
} \
void scpp_box_##T##_output(const T& input) { output(input); } \
void scpp_box_##T##_kind(int64& out, const T& input, int64 tag) { out = mask(input.kind()) == tag; } \
void scpp_box_##T##_present(int64& out, const T& input) { out = input.kind() != boxed_kind::null; } \
void scpp_box_##T##_empty(int64& out, const T& input) { out = input.empty(); } \
void scpp_box_##T##_clear(T& input) { input.clear(); } \
void scpp_box_##T##_clean(T& input) { input.clean(); } \
void scpp_box_##T##_append(T& input, const T& value) { input.append(value); } \
void scpp_box_##T##_step_increment(T& input) { input = boxed_increment_##T(input); } \
void scpp_box_##T##_step_decrement(T& input) { input = boxed_decrement_##T(input); } \
void scpp_box_##T##_complement(int64& out, const T& input) { out = ~input.get_integer(); } \
void scpp_box_##T##_limit(int64& out, const T& input) { out = input.iteration_limit(); } \
void scpp_box_##T##_next(int64& ok, const T& input, int64& pos, int64 limit, T& value, mixed* key) { advance(ok, input, pos, limit, value, key); } \
void scpp_box_##T##_probe(T& out, const T& input, const path_key& key) { input.source_check_container(); out = input.source_read(key.get()); } \
void scpp_box_##T##_nullable_string(T& out, const nullable_string& v) { out = v.has_value() ? T::from_string(v.value()) : T{}; } \
void scpp_box_##T##_nullable_int(T& out, int64 v) { out = T::from_integer(v); } \
void scpp_box_##T##_nullable_bool(T& out, int64 v) { out = T::from_boolean(v != 0); } \
void scpp_box_##T##_nullable_float64_bits(T& out, int64 v) { out = T::from_floating(std::bit_cast<double>(v)); } \
void scpp_box_##T##_has(int64& out, const T& input, const path_key& key, int64 negate) { \
    const bool found = key.text ? input.source_has(*key.text) : input.source_has(key.index); out = found != (negate != 0); \
} \
void scpp_box_##T##_remove(int64& out, T& input, const path_key& key) { \
    out = key.text ? input.source_remove(*key.text) : input.source_remove(key.index); \
}

extern "C" {
SCPP_BOX_API(mixed)
SCPP_BOX_API(dynamic)
}
#undef SCPP_BOX_API

#define SCPP_PATH_STEP(T, OP) \
extern "C" void scpp_box_##T##_box_path_##OP(T& root, const path_key* keys, int64 depth, const path_key* leaf) { \
    T old; \
    path<T>(root, keys, depth, leaf, nullptr, nullptr, &old, false); \
    auto changed = boxed_##OP##_##T(old); \
    path<T>(root, keys, depth, leaf, &changed, nullptr, nullptr, true); \
}
SCPP_PATH_STEP(mixed, increment)
SCPP_PATH_STEP(mixed, decrement)
SCPP_PATH_STEP(dynamic, increment)
SCPP_PATH_STEP(dynamic, decrement)
#undef SCPP_PATH_STEP
