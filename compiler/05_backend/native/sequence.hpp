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
// The vector owns each shared field. Local records use the IR's lexical guards.
template<class Record, auto... Members>
struct owned_record_element {
    static_assert(__is_trivially_copyable(Record));
    Record value;

    explicit owned_record_element(const Record& source) noexcept : value(source) {
        sequence_owner owners[]{owner(value.*Members)...};
        for (auto held : owners) if (held) held->retain_strong();
    }
    owned_record_element(const owned_record_element& other) noexcept : owned_record_element(other.value) {}
    owned_record_element(owned_record_element&& other) noexcept : value{} {
        (transfer(value.*Members, other.value.*Members), ...);
    }
    owned_record_element& operator=(owned_record_element&& other) noexcept {
        if (this != &other) (transfer(value.*Members, other.value.*Members), ...);
        return *this;
    }
    ~owned_record_element() {
        sequence_owner owners[]{owner(value.*Members)...};
        for (size_t i = sizeof...(Members); i; --i)
            if (auto held = owners[i - 1]) held->release_strong();
    }

private:
    static sequence_owner owner(sequence_owner field) noexcept { return field; }
    template<class T> static sequence_owner owner(T) noexcept { return nullptr; }
    static void transfer(sequence_owner& dest, sequence_owner& src) noexcept {
        auto old = dest;
        dest = src;
        src = nullptr;
        if (old) old->release_strong();
    }
    template<class T> static void transfer(T& dest, T& src) noexcept { dest = src; }
};
template<class T> inline const T& sequence_slot(const sequence& values, scpp::int64 index) {
    return *reinterpret_cast<const T*>(values.slot(index, sizeof(T)));
}
template<class T> inline T& sequence_slot(sequence& values, scpp::int64 index) {
    return *reinterpret_cast<T*>(values.slot(index, sizeof(T)));
}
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

inline void reserve_records(sequence& dst, scpp::int64 count, size_t width) {
    if (count < 0) scpp::detail::collection_value_error("negative_vector_capacity");
    if (static_cast<uint64_t>(count) > scpp::detail::vector_capacity_limit(width))
        scpp::detail::collection_length("vector_capacity_out_of_range");
    dst.reserve(static_cast<uint64_t>(count));
}
inline void compact_sequence(sequence& dst, scpp::int64 count, size_t width) {
    if (count < 0) scpp::detail::collection_value_error("negative_vector_capacity");
    if (static_cast<uint64_t>(count) > scpp::detail::vector_capacity_limit(width))
        scpp::detail::collection_length("vector_capacity_out_of_range");
    dst.compact(static_cast<uint64_t>(count));
}
inline void resize_sequence(sequence& dst, scpp::int64 count, const void* fill, size_t width) {
    if (count < 0) scpp::detail::collection_value_error("negative_vector_size");
    if (static_cast<uint64_t>(count) > scpp::detail::vector_capacity_limit(width))
        scpp::detail::collection_length("vector_capacity_out_of_range");
    dst.resize(static_cast<uint64_t>(count), fill);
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
