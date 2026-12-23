#pragma once

#include <cstddef>
#include <cstdint>

struct direct_vector {
    long long* begin = nullptr;
    long long* end = nullptr;
    long long* limit = nullptr;

    ~direct_vector();

    std::size_t size() const { return begin ? end - begin : 0; }
    std::size_t capacity() const { return begin ? limit - begin : 0; }
    long long at(std::size_t index) const { return begin[index]; }
    void clear() { end = begin; }
    void reserve(std::size_t capacity_needed);
};

static_assert(offsetof(direct_vector, begin) == 0 && offsetof(direct_vector, end) == 8
              && offsetof(direct_vector, limit) == 16 && sizeof(direct_vector) == 24);

extern "C" void direct_vector_grow(direct_vector*);
extern "C" void fill_direct(direct_vector*, std::int64_t);
extern "C" void fill_hand_cpp(direct_vector*, std::int64_t);
