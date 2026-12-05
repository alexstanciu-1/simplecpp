#pragma once
#include "../sequence/vector_buffer.hpp"
#include <scpp/value_error.hpp>
#include <algorithm>
#include <cstdint>
#include <vector>

template<class Entry>
static void llvm_vector_relocate(std::vector<Entry>& target, Entry& item) {
    target.emplace_back(std::move(item));
}

template<class Entry>
static void llvm_vector_capacity(std::vector<Entry>& values, int64_t request, bool compact) {
    if (request < 0) throw scpp::ValueError("negative_vector_capacity");
    if (uint64_t(request) > scpp::detail::vector_capacity_limit(sizeof(Entry))) throw std::length_error("vector_capacity_out_of_range");
    if (uint64_t(request) > UINT32_MAX) throw std::length_error("vector_too_large");
    const auto capacity = std::max(values.size(), static_cast<size_t>(request));
    if (capacity == values.capacity() || (!compact && capacity < values.capacity())) return;
    std::vector<Entry> next;
    next.reserve(capacity);
    for (auto& item : values) llvm_vector_relocate(next, item);
    values.swap(next);
    while (!next.empty()) next.pop_back();
}

template<class Entry, class Fill>
static void llvm_vector_resize(std::vector<Entry>& values, int64_t count, const Fill& fill) {
    if (count < 0) throw scpp::ValueError("negative_vector_size");
    if (uint64_t(count) > scpp::detail::vector_capacity_limit(sizeof(Entry))) throw std::length_error("vector_capacity_out_of_range");
    if (uint64_t(count) > UINT32_MAX) throw std::length_error("vector_too_large");
    const auto size = static_cast<size_t>(count);
    const auto before = values.size();
    while (values.size() > size) values.pop_back();
    if (size <= before) return;
    if (size > values.capacity()) {
        // Finish reading a potentially aliased fill before relocating its collection.
        std::vector<Entry> suffix;
        suffix.reserve(size - before);
        while (suffix.size() < size - before) suffix.emplace_back(fill);
        llvm_vector_capacity(values, count, false);
        for (auto& item : suffix) values.emplace_back(std::move(item));
        return;
    }
    try {
        while (values.size() < size) values.emplace_back(fill);
    } catch (...) {
        while (values.size() > before) values.pop_back();
        throw;
    }
}

template<class Entry>
static bool llvm_vector_remove(std::vector<Entry>& values, int64_t index) {
    if (index < 0 || static_cast<uint64_t>(index) >= values.size()) return false;
    values.erase(values.begin() + index);
    return true;
}

