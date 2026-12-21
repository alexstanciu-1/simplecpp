#include "fixture.hpp"
#include "main.cpp"
#include "../ordered_swiss.hpp"

#include <scpp/mt_segments.hpp>
#include <algorithm>
#include <array>
#include <bit>
#include <cstddef>
#include <cstring>
#include <memory>
#include <optional>
#include <random>
#include <span>
#include <stdexcept>
#include <type_traits>
#include <vector>

#if defined(__SSE2__) && defined(__x86_64__)
#include <emmintrin.h>
#endif

using word = std::int64_t;
using entry = scpp_scalar::r_LookupEntry;
using bucket = scpp_scalar::r_LookupBucket;

static_assert(std::endian::native == std::endian::little);
static_assert(std::is_standard_layout_v<entry> && std::is_trivially_copyable_v<entry>);
static_assert(sizeof(entry) == 16 && offsetof(entry, f_value) == 8);
static_assert(std::is_standard_layout_v<bucket> && std::is_trivially_copyable_v<bucket>);
static_assert(sizeof(bucket) == 16 && offsetof(bucket, f_slot) == 8);

constexpr unsigned group_width = 16;
constexpr unsigned char empty = 128;
constexpr unsigned char deleted = 254;
constexpr unsigned char sentinel = 255;

struct lookup_fixture {
    scpp::vector_int64 controls;
    scpp_ir::sequence buckets{scpp::detail::vector_element_layout<bucket>};
    scpp_ir::sequence entries{scpp::detail::vector_element_layout<entry>};
    scpp::vector_bool_t live;
    scpp::vector_int64 queries;
    std::optional<scpp::mt::segment> query_view;
    std::optional<ordered_swiss> swiss;
    word checksum = 0;
};

static std::uint64_t integer_hash(word key) {
    auto bits = static_cast<std::uint64_t>(key);
    bits ^= bits >> 33;
    bits *= 11400714819323198485ULL;
    return bits ^ (bits >> 29);
}

struct masks { unsigned candidates; unsigned vacant; };

static masks read_group(const unsigned char* controls, unsigned char tag) {
#if defined(__SSE2__) && defined(__x86_64__)
    const auto block = _mm_loadu_si128(reinterpret_cast<const __m128i_u*>(controls));
    const auto compare_tag = _mm_cmpeq_epi8(block, _mm_set1_epi8(static_cast<char>(tag)));
    const auto compare_empty = _mm_cmpeq_epi8(block, _mm_set1_epi8(static_cast<char>(empty)));
    return {static_cast<unsigned>(_mm_movemask_epi8(compare_tag)),
            static_cast<unsigned>(_mm_movemask_epi8(compare_empty))};
#else
    masks result{};
    for (unsigned lane = 0; lane < group_width; ++lane) {
        result.candidates |= static_cast<unsigned>(controls[lane] == tag) << lane;
        result.vacant |= static_cast<unsigned>(controls[lane] == empty) << lane;
    }
    return result;
#endif
}

static void set_control(std::span<unsigned char> controls, std::size_t count,
                        std::size_t slot, unsigned char tag) {
    controls[slot] = tag;
    if (slot < group_width - 1) controls[count + slot] = tag;
}

static std::size_t empty_bucket(std::span<const unsigned char> controls, std::size_t count, std::uint64_t hash) {
    const auto mask = count - 1;
    auto start = (hash >> 7) & mask;
    for (std::size_t step = 0; step < count; step += group_width) {
        const auto vacant = read_group(controls.data() + start, hash & 127).vacant;
        if (vacant != 0) return (start + std::countr_zero(vacant)) & mask;
        start = (start + step + group_width) & mask;
    }
    throw std::logic_error("lookup fixture is full");
}

static std::unique_ptr<lookup_fixture> populate(std::span<const entry> input, word erased = -1) {
    auto owner = std::make_unique<lookup_fixture>();
    auto count = static_cast<std::size_t>(group_width);
    while (input.size() > count / 8 * 7 - 1) count *= 2;

    std::vector<unsigned char> controls(count + group_width, empty);
    controls[count - 1] = sentinel;
    std::vector<bucket> buckets(count);

    owner->entries.reserve(input.size());
    owner->live.reserve(static_cast<word>(input.size()));
    std::size_t erase_bucket = count;
    for (std::size_t slot = 0; slot < input.size(); ++slot) {
        const auto& row = input[slot];
        const auto hash = integer_hash(row.f_key);
        const auto position = empty_bucket(controls, count, hash);
        buckets[position] = {row.f_key, static_cast<word>(slot)};
        set_control(controls, count, position, hash & 127);
        owner->entries.append_copy(&row);
        owner->live.append(static_cast<word>(slot) != erased);
        if (static_cast<word>(slot) == erased) erase_bucket = position;
    }
    if (erase_bucket != count) set_control(controls, count, erase_bucket, deleted);

    owner->buckets.reserve(count);
    for (const auto& cell : buckets) owner->buckets.append_copy(&cell);
    owner->controls.reserve(static_cast<word>(controls.size() / sizeof(word)));
    for (std::size_t byte = 0; byte < controls.size(); byte += sizeof(word)) {
        word packed;
        std::memcpy(&packed, controls.data() + byte, sizeof(packed));
        owner->controls.append(packed);
    }
    return owner;
}

static void add_queries(lookup_fixture& owner, std::span<const word> keys, word expected) {
    owner.queries.reserve(static_cast<word>(keys.size()));
    for (auto key : keys) owner.queries.append(key);
    owner.query_view = scpp::mt::job::borrow_read(owner.queries, 0, owner.queries.size());
    owner.checksum = expected;
}

lookup_fixture* make_lookup_fixture(word size, bool misses, bool use_ordered_swiss) {
    std::vector<entry> entries;
    std::vector<word> queries;
    entries.reserve(size);
    queries.reserve(size);
    for (word slot = 0; slot < size; ++slot) {
        const word key = ((slot * 48271) & 2147483647) * 2 - 2147483648;
        entries.push_back({key, slot + 1});
        queries.push_back(key + (misses ? 1 : 0));
    }
    std::mt19937 engine(65491);
    std::shuffle(queries.begin(), queries.end(), engine);
    auto owner = use_ordered_swiss ? std::make_unique<lookup_fixture>() : populate(entries);
    if (use_ordered_swiss) {
        auto& table = owner->swiss.emplace();
        table.reserve(size);
        for (const auto& row : entries) table.put(row.f_key, row.f_value);
    }
    add_queries(*owner, queries, misses ? -size : size * (size + 1) / 2);
    return owner.release();
}

void drop_lookup_fixture(lookup_fixture* owner) noexcept { delete owner; }

lookup_input lookup_view(const lookup_fixture& owner) noexcept {
    if (owner.swiss) return {&*owner.swiss, nullptr, nullptr, &*owner.query_view, owner.checksum};
    return {&owner.controls, &owner.buckets, &owner.entries, &*owner.query_view, owner.checksum};
}

word handwritten_lookup(const void* controls_arg, const void* buckets_arg, const void* entries_arg, const void* queries_arg) {
    const auto& controls = scpp::detail::vector_cursor_access::buffer_storage(
        *static_cast<const scpp::vector_int64*>(controls_arg));
    const auto& buckets = *static_cast<const scpp_ir::sequence*>(buckets_arg);
    const auto& entries = *static_cast<const scpp_ir::sequence*>(entries_arg);
    const auto& queries = *static_cast<const scpp::mt::segment*>(queries_arg);
    const auto count = buckets.size();
    if (count < group_width || (count & (count - 1)) != 0 || controls.size() * sizeof(word) < count + 15) return -2;

    const auto mask = count - 1;
    const auto cells = std::span(reinterpret_cast<const bucket*>(buckets.data()), count);
    const auto ordered = std::span(reinterpret_cast<const entry*>(entries.data()), entries.size());
    const auto limit = queries.count();
    if (limit == 0) return 0;
    const auto keys = std::span(static_cast<const word*>(queries.checked_read_at(0)), static_cast<std::size_t>(limit));
    word checksum = 0;
    for (const auto key : keys) {
        const auto hash = integer_hash(key);
        auto start = (hash >> 7) & mask;
        word value = -1;
        bool found = false;
        for (std::size_t step = 0; step < count; step += group_width) {
            const auto group = read_group(controls.data() + start, hash & 127);
            auto candidates = group.candidates;
            while (candidates != 0) {
                const auto position = (start + std::countr_zero(candidates)) & mask;
                const auto& candidate = cells[position];
                if (candidate.f_key == key) {
                    const auto slot = static_cast<std::uint64_t>(candidate.f_slot);
                    if (slot >= ordered.size()) throw std::out_of_range("sequence_index_out_of_range");
                    value = ordered[slot].f_value;
                    found = true;
                    break;
                }
                candidates &= candidates - 1;
            }
            if (found || group.vacant != 0) break;
            start = (start + step + group_width) & mask;
        }
        checksum += value;
    }
    return checksum;
}

word emitted_cpp_lookup(const void* controls, const void* buckets, const void* entries, const void* queries) {
    return scpp_scalar::fn_ordered_lookup(*static_cast<const scpp::vector_int64*>(controls),
        *static_cast<const scpp_ir::sequence*>(buckets), *static_cast<const scpp_ir::sequence*>(entries), queries);
}

word ordered_swiss_lookup(const void* table_arg, const void*, const void*, const void* queries_arg) {
    const auto& table = *static_cast<const ordered_swiss*>(table_arg);
    const auto& queries = *static_cast<const scpp::mt::segment*>(queries_arg);
    const auto limit = queries.count();
    if (limit == 0) return 0;
    const auto keys = std::span(static_cast<const word*>(queries.checked_read_at(0)), static_cast<std::size_t>(limit));
    word checksum = 0;
    for (const auto key : keys) checksum += table.find_or(key, -1);
    return checksum;
}

void check_ordered_lookup() {
    constexpr std::array<lookup_fn, 3> paths{handwritten_lookup, emitted_cpp_lookup, fn_ordered_lookup};
    std::vector<entry> colliding;
    // At ring size 32 these keys start on the sentinel and share a fingerprint.
    for (word key = 0; colliding.size() < 21; ++key) {
        const auto hash = integer_hash(key);
        if (((hash >> 7) & 31) == 31 && (hash & 127) == 7) {
            colliding.push_back({key, static_cast<word>(colliding.size()) + 1});
        }
    }
    const auto missing = colliding.back().f_key;
    colliding.pop_back();
    auto owner = populate(colliding, 0);
    for (std::size_t slot = 0; slot <= colliding.size(); ++slot) {
        // Check each lookup independently, including live candidates beyond the first group.
        const word key = slot == colliding.size() ? missing : colliding[slot].f_key;
        const word expected = slot == colliding.size() || !owner->live.at(static_cast<word>(slot)) ? -1 : colliding[slot].f_value;
        owner->queries.clear();
        add_queries(*owner, std::span(&key, 1), expected);
        const auto view = lookup_view(*owner);
        for (const auto path : paths) {
            if (path(view.table, view.buckets, view.entries, view.queries) != expected)
                throw std::runtime_error("wrapped probe or tombstone check failed");
        }
    }
}
