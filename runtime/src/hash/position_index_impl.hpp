#include <algorithm>

namespace scpp {
template<class Key>
std::uint32_t position_index<Key>::probe(Key key, std::uint64_t hash) const noexcept {
    std::uint32_t cursor = 0;
    for (;;) {
        auto slot = buckets_.next(hash, cursor).position;
        if (slot == missing || ids_[slot] == key) return slot;
    }
}

template<class Key>
position_index<Key>::position_index(const Key* data, std::size_t count, int64 strategy, int64 budget)
    : direct_address_(strategy == 1) {
    if (budget < 0) throw std::length_error("index_direct_budget_exceeded");
    if (!count) return;
    if (direct_address_) {
        auto ends = std::minmax_element(data, data + count);
        minimum_ = *ends.first;
        auto last = distance(*ends.second, minimum_);
        if (last >= static_cast<std::uint64_t>(budget) / sizeof(std::uint32_t) || last >= direct_.max_size())
            throw std::length_error("index_direct_budget_exceeded");
        direct_.assign(static_cast<std::size_t>(last) + 1, missing);
        for (std::size_t i = 0; i < count; ++i) {
            auto& slot = direct_[distance(data[i], minimum_)];
            if (slot != missing) throw std::invalid_argument("duplicate_index_id");
            slot = static_cast<std::uint32_t>(i);
        }
    } else {
        if (count > UINT32_MAX / 2) throw std::length_error("hash_index_capacity_limit");
        detail::concrete_hash_index table(std::max<std::size_t>(4, count * 2), count);
        buckets_.swap(table);
        ids_ = data;
        for (std::uint32_t i = 0; i < count; ++i) {
            auto hash = detail::hash_integer(data[i]);
            if (probe(data[i], hash) != missing) throw std::invalid_argument("duplicate_index_id");
            buckets_.add(hash, i);
        }
    }
}

template<class Key>
std::uint32_t position_index<Key>::find_position(Key key) const noexcept {
    std::uint32_t slot = missing;
    if (direct_address_) {
        auto offset = distance(key, minimum_);
        if (offset < direct_.size()) slot = direct_[offset];
    } else slot = probe(key, detail::hash_integer(key));
    return slot;
}

template<class Key>
nullable_int64 position_index<Key>::find(Key key) const {
    const auto slot = find_position(key);
    return slot == missing ? nullable_int64{} : nullable_int64{static_cast<int64>(slot)};
}
}
