#pragma once

#ifndef SCPP_DETAIL_SHARED_VECTOR_STORAGE_HPP
#include "shared_vector_storage.hpp"
#endif

#include <cstddef>
#include <new>
#include <type_traits>
#include <utility>

namespace scpp::detail {

// One descriptor address per native element type, including across translation units.
template<class T>
inline constexpr element_layout vector_element_layout = [] {
    static_assert(std::is_copy_constructible_v<T>);
    static_assert(std::is_nothrow_move_constructible_v<T>);
    static_assert(std::is_nothrow_move_assignable_v<T>);
    static_assert(std::is_nothrow_destructible_v<T>);
    element_layout layout{sizeof(T), alignof(T), nullptr, nullptr, nullptr, nullptr};
    if constexpr (!std::is_trivially_copyable_v<T>) {
        layout.copy = [](unsigned char* dst, const unsigned char* src, std::size_t count) {
            std::size_t live = 0;
            try {
                for (; live < count; ++live)
                    ::new (dst + live * sizeof(T)) T(*reinterpret_cast<const T*>(src + live * sizeof(T)));
            } catch (...) {
                while (live) reinterpret_cast<T*>(dst + --live * sizeof(T))->~T();
                throw;
            }
        };
        layout.move = [](unsigned char* dst, unsigned char* src, std::size_t count) noexcept {
            for (std::size_t i = 0; i < count; ++i)
                ::new (dst + i * sizeof(T)) T(std::move(*reinterpret_cast<T*>(src + i * sizeof(T))));
        };
        layout.shift_left = [](unsigned char* first, std::size_t suffix) noexcept {
            for (std::size_t i = 0; i < suffix; ++i)
                *reinterpret_cast<T*>(first + i * sizeof(T)) =
                    std::move(*reinterpret_cast<T*>(first + (i + 1) * sizeof(T)));
        };
    }
    if constexpr (!std::is_trivially_destructible_v<T>) {
        layout.destroy = [](unsigned char* data, std::size_t count) noexcept {
            while (count) reinterpret_cast<T*>(data + --count * sizeof(T))->~T();
        };
    }
    return layout;
}();

}
