#ifndef SCPP_IR_SEQUENCE_HPP
#define SCPP_IR_SEQUENCE_HPP
#include <scpp/detail/vector_application_storage.hpp>
#include <scpp/vectors.hpp>
#include <scpp/owner_access.hpp>

namespace scpp_ir {
// Only equal prepared vector specializations can reach this move assignment.
struct sequence final : scpp::detail::vector_storage {
    using vector_storage::vector_storage;
    sequence(const sequence&) = default;
    sequence(sequence&&) noexcept = default;
    sequence& operator=(sequence&& other) noexcept {
        vector_storage::operator=(static_cast<vector_storage&&>(other));
        return *this;
    }
};
using sequence_layout = scpp::detail::element_layout;
using sequence_drop = void (*)(const void*) noexcept;

// Each occupied pointer owns one strong count. Relocation transfers that count.
using sequence_owner = scpp::application_control*;
inline constexpr sequence_layout shared_elements{
    sizeof(sequence_owner), alignof(sequence_owner),
    [](unsigned char* dest, const unsigned char* src, size_t count) {
        while (count--) {
            auto owner = *reinterpret_cast<const sequence_owner*>(src);
            if (owner) owner->retain_strong();
            ::new (scpp::detail::collection_slot{dest}) sequence_owner(owner);
            src += sizeof(owner);
            dest += sizeof(owner);
        }
    },
    [](unsigned char* dest, unsigned char* src, size_t count) noexcept {
        __builtin_memcpy(dest, src, count * sizeof(sequence_owner));
        auto owners = reinterpret_cast<sequence_owner*>(src);
        while (count) owners[--count] = nullptr;
    },
    [](unsigned char* data, size_t count) noexcept {
        auto owners = reinterpret_cast<sequence_owner*>(data);
        while (count) if (auto owner = owners[--count]) owner->release_strong();
    },
    [](unsigned char* data, size_t suffix) noexcept {
        auto owners = reinterpret_cast<sequence_owner*>(data);
        if (auto old = *owners) old->release_strong();
        __builtin_memmove(owners, owners + 1, suffix * sizeof(sequence_owner));
        owners[suffix] = nullptr;
    }
};
inline sequence_owner& owner_slot(sequence& values, scpp::int64 index) {
    return *reinterpret_cast<sequence_owner*>(values.slot(index, sizeof(sequence_owner)));
}
inline void set_owner(sequence& values, scpp::int64 index, sequence_owner value) {
    auto& slot = owner_slot(values, index);
    if (value) value->retain_strong();
    auto old = slot;
    slot = value;
    if (old) old->release_strong();
}

// Only lowered records with byte-copyable fields use these operations. The
// by-value argument is live even when allocation or destination lookup fails.
struct record_argument {
    const void* receiver;
    sequence_drop drop;
    ~record_argument() { if (drop) drop(receiver); }
};
inline void append_record(sequence& dst, const void* src, sequence_drop drop) {
    record_argument argument{src, drop};
    dst.append_copy(src);
}
inline void set_record(sequence& dst, scpp::int64 index, const void* src, size_t width, sequence_drop drop) {
    record_argument argument{src, drop};
    __builtin_memmove(dst.slot(index, width), src, width);
}

template<class T> inline void append_sequence(sequence& dst, T value) {
    ::new (scpp::detail::collection_slot{dst.fresh_slot(sizeof(T))}) T(static_cast<T&&>(value));
    dst.finish_append();
}
template<class T> inline void set_sequence(sequence& dst, scpp::int64 index, T value) {
    *reinterpret_cast<T*>(dst.slot(index, sizeof(T))) = static_cast<T&&>(value);
}
}
#endif
