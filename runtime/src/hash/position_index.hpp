#ifndef SCPP_POSITION_INDEX_HPP
#define SCPP_POSITION_INDEX_HPP
#include <scpp/carriers.hpp>
#include <scpp/detail/trivial_append_cursor.hpp>
#include <vector>

namespace scpp {
template<class Key>
class position_index final {
    static constexpr std::uint32_t missing = UINT32_MAX;
    const Key* ids_ = nullptr;
    detail::concrete_hash_index buckets_;
    std::vector<std::uint32_t> direct_;
    Key minimum_{};
    bool direct_address_;

    std::uint32_t probe(Key key, std::uint64_t hash) const noexcept;
    static std::uint64_t distance(Key key, Key base) noexcept {
        return static_cast<std::uint64_t>(key) - static_cast<std::uint64_t>(base);
    }
public:
    position_index(const Key* data, std::size_t count, int64 strategy, int64 budget);
    // Native lowering only. UINT32_MAX is reserved for a missing position.
    std::uint32_t find_position(Key key) const noexcept;
    nullable_int64 find(Key key) const;
};
template<class Vector>
auto index_positions(const Vector& ids, int64 strategy, int64 budget = 64 * 1024 * 1024) {
    using key_type = decltype(ids.at(int64{}));
    return position_index<key_type>(detail::vector_cursor_access::position_data<key_type>(ids),
        static_cast<std::size_t>(ids.size()), strategy, budget);
}
}
#endif
