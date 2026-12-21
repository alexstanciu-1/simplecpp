#pragma once

#include "vector_buffer.hpp"

#include <cstring>
#include <type_traits>

namespace scpp_probe {

template<class T>
class typed_vector {
    static_assert(std::is_integral_v<T> && !std::is_same_v<T, bool>);
    T* begin_ = nullptr;
    T* end_ = nullptr;
    T* limit_ = nullptr;

public:
    using value_type = T;

    typed_vector() = default;
    typed_vector(const typed_vector& other) {
        reserve(other.size());
        if (const auto count = other.size()) {
            std::memcpy(begin_, other.begin_, count * sizeof(T));
            end_ = begin_ + count;
        }
    }
    typed_vector& operator=(const typed_vector&) = delete;

    ~typed_vector() { release(); }

    std::size_t size() const noexcept { return begin_ ? end_ - begin_ : 0; }
    std::size_t capacity() const noexcept { return begin_ ? limit_ - begin_ : 0; }
    const T* data() const noexcept { return begin_; }
    void clear() noexcept { end_ = begin_; }
    const T& operator[](std::size_t index) const noexcept { return begin_[index]; }
    const T& at(std::size_t index) const {
        if (index >= size()) {
            throw std::out_of_range("typed_vector index out of range");
        }
        return (*this)[index];
    }

    void reserve(std::size_t capacity_needed) {
        if (capacity_needed <= capacity()) {
            return;
        }
        const auto count = size();
        auto* replacement = reinterpret_cast<T*>(
            scpp::detail::vector_allocate(capacity_needed, sizeof(T), alignof(T)));
        if (count) {
            std::memcpy(replacement, begin_, count * sizeof(T));
        }
        release();
        begin_ = replacement;
        end_ = replacement + count;
        limit_ = replacement + capacity_needed;
    }

    void push_back(T value) {
        if (end_ == limit_) {
            reserve(scpp::detail::vector_growth(capacity(), size() + 1, sizeof(T)));
        }
        *end_++ = value;
    }

private:
    void release() noexcept {
        scpp::detail::vector_deallocate(reinterpret_cast<unsigned char*>(begin_), alignof(T));
    }
};

} // namespace scpp_probe
