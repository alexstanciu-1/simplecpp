#include "fixture.hpp"
#include "main.cpp"

#include <scpp/mt_segments.hpp>
#include <cstddef>
#include <memory>
#include <optional>
#include <span>
#include <type_traits>

using entry = scpp_scalar::r_OrderedEntry;
using word = std::int64_t;
using live_view = scpp::mt::segment;

static_assert(std::is_standard_layout_v<entry> && std::is_trivially_copyable_v<entry>);
static_assert(sizeof(entry) == 16 && offsetof(entry, f_value) == 8);
static_assert(sizeof(bool) == 1);

struct fixture {
    scpp_ir::sequence entries{scpp::detail::vector_element_layout<entry>};
    scpp::vector_bool_t flags;
    std::optional<live_view> live;
    word checksum = 0;
    word digest = 0;
    word live_count = 0;
};

static std::uint64_t mix(std::uint64_t word) {
    word = (word ^ (word >> 30)) * 0xbf58476d1ce4e5b9ULL;
    word = (word ^ (word >> 27)) * 0x94d049bb133111ebULL;
    return word ^ (word >> 31);
}

static bool is_live(word slot, holes pattern) {
    switch (pattern) {
        case holes::none: return true;
        case holes::alternating: return (slot & 1) == 0;
        case holes::scattered: return (mix(static_cast<std::uint64_t>(slot) + 1) & 1) == 0;
        case holes::all: return false;
    }
    return false;
}

fixture* make_fixture(word size, holes pattern, bool mismatched) {
    auto owner = std::make_unique<fixture>();
    owner->entries.reserve(size);
    owner->flags.reserve(size);
    for (word slot = 0; slot < size; ++slot) {
        const word key = ((slot * 48271) & 2147483647) * 2 - 2147483648;
        const entry value{key, slot + 1};
        const bool present = is_live(slot, pattern);
        owner->entries.append_copy(&value);
        owner->flags.append(present);
        if (present) {
            owner->checksum += (key & 255) + value.f_value;
            owner->digest = (owner->digest * 257 + value.f_value) & 2147483647;
            ++owner->live_count;
        }
    }
    owner->live = scpp::mt::job::borrow_read(owner->flags, 0, mismatched ? size - 1 : size);
    return owner.release();
}

void drop_fixture(fixture* owner) noexcept { delete owner; }

scan_input scan_view(const fixture& owner) noexcept {
    return {&owner.entries, &*owner.live, owner.checksum, owner.digest, owner.live_count};
}

template<bool Digest>
static word handwritten(const void* entries, const void* live) {
    const auto& storage = *static_cast<const scpp_ir::sequence*>(entries);
    const auto& flags = *static_cast<const live_view*>(live);
    const auto length = storage.size();
    if (static_cast<word>(length) != flags.count()) return -1;
    if (length == 0) return 0;
    const auto rows = std::span(reinterpret_cast<const entry*>(storage.data()), length);
    const auto present = std::span(static_cast<const bool*>(flags.read_at(0)), length);
    word result = 0;
    for (std::size_t slot = 0; slot < length; ++slot) {
        if (present[slot]) {
            const auto& row = rows[slot];
            if constexpr (Digest) {
                result = (result * 257 + row.f_value) & 2147483647;
            } else {
                result += (row.f_key & 255) + row.f_value;
            }
        }
    }
    return result;
}

word handwritten_scan(const void* entries, const void* live) { return handwritten<false>(entries, live); }
word handwritten_digest(const void* entries, const void* live) { return handwritten<true>(entries, live); }

word emitted_cpp_scan(const void* entries, const void* live) {
    return scpp_scalar::fn_ordered_scan(*static_cast<const scpp_ir::sequence*>(entries), live);
}

word emitted_cpp_digest(const void* entries, const void* live) {
    return scpp_scalar::fn_ordered_digest(*static_cast<const scpp_ir::sequence*>(entries), live);
}
