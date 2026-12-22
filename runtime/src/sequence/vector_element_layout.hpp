#pragma once

#ifndef SCPP_DETAIL_SHARED_VECTOR_STORAGE_HPP
#include "shared_vector_storage.hpp"
#endif

#include "collection_operations.hpp"

namespace scpp::detail {

// One descriptor address per native element type, including across translation units.
template<class T>
inline constexpr element_layout vector_element_layout = [] {
    static_assert(__is_constructible(T, const T&));
    static_assert(__is_nothrow_constructible(T, T&&));
    static_assert(__is_nothrow_assignable(T&, T&&));
    static_assert(__is_nothrow_destructible(T));
    element_layout layout{sizeof(T), alignof(T), nullptr, nullptr, nullptr, nullptr};
    if constexpr (!__is_trivially_copyable(T)) {
        layout.copy = [](const element_layout*, unsigned char* dst, const unsigned char* src, ::size_t count) {
            ::size_t live = 0;
            try {
                for (; live < count; ++live)
                    ::new (::scpp::detail::collection_slot{dst + live * sizeof(T)}) T(*reinterpret_cast<const T*>(src + live * sizeof(T)));
            } catch (...) {
                while (live) reinterpret_cast<T*>(dst + --live * sizeof(T))->~T();
                throw;
            }
        };
        layout.move = [](const element_layout*, unsigned char* dst, unsigned char* src, ::size_t count) noexcept {
            for (::size_t i = 0; i < count; ++i)
                ::new (::scpp::detail::collection_slot{dst + i * sizeof(T)}) T(static_cast<T&&>(*reinterpret_cast<T*>(src + i * sizeof(T))));
        };
        layout.shift_left = [](const element_layout*, unsigned char* first, ::size_t suffix) noexcept {
            for (::size_t i = 0; i < suffix; ++i)
                *reinterpret_cast<T*>(first + i * sizeof(T)) =
                    static_cast<T&&>(*reinterpret_cast<T*>(first + (i + 1) * sizeof(T)));
        };
    }
    if constexpr (!__is_trivially_destructible(T)) {
        layout.destroy = [](const element_layout*, unsigned char* data, ::size_t count) noexcept {
            while (count) reinterpret_cast<T*>(data + --count * sizeof(T))->~T();
        };
    }
    return layout;
}();

}
