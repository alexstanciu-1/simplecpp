#ifndef SCPP_IR_SEQUENCE_HPP
#define SCPP_IR_SEQUENCE_HPP
#include <scpp/detail/vector_application_storage.hpp>
#include <scpp/vectors.hpp>
#include <scpp/owner_access.hpp>

#include <optional>

namespace scpp_ir {
// Only equal prepared vector specializations can reach this move assignment.
struct sequence final : scpp::detail::vector_storage {
    using vector_storage::vector_storage;
    sequence(const sequence&) = default;
    sequence& operator=(const sequence&) = default;
    sequence(sequence&&) noexcept = default;
    sequence& operator=(sequence&& other) noexcept {
        vector_storage::operator=(static_cast<vector_storage&&>(other));
        return *this;
    }
};
using optional_sequence = std::optional<sequence>;
using sequence_layout = scpp::detail::element_layout;
using sequence_drop = void (*)(const void*) noexcept;

// Each occupied slot holds one reference. Relocation transfers it without changing its count.
using sequence_owner = scpp::application_control*;
template<auto Retain, auto Release> inline constexpr sequence_layout handle_elements{
    sizeof(sequence_owner), alignof(sequence_owner),
    [](unsigned char* dest, const unsigned char* src, size_t count) {
        while (count--) {
            auto owner = *reinterpret_cast<const sequence_owner*>(src);
            if (owner) (owner->*Retain)();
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
        while (count) if (auto owner = owners[--count]) (owner->*Release)();
    },
    [](unsigned char* data, size_t suffix) noexcept {
        auto owners = reinterpret_cast<sequence_owner*>(data);
        if (auto old = *owners) (old->*Release)();
        __builtin_memmove(owners, owners + 1, suffix * sizeof(sequence_owner));
        owners[suffix] = nullptr;
    }
};
inline constexpr auto& shared_elements = handle_elements<&scpp::application_control::retain_strong, &scpp::application_control::release_strong>;
inline constexpr auto& weak_elements = handle_elements<&scpp::application_control::retain_weak, &scpp::application_control::release_weak>;

// A managed element owns one count for every raw handle member in its record.
template<auto Member, bool Weak>
struct record_owner_member {
    template<class Record> static void retain(Record& record) noexcept {
        if (auto held = record.*Member) {
            if constexpr (Weak) held->retain_weak();
            else held->retain_strong();
        }
    }

    template<class Record> static void clear(Record& record) noexcept {
        record.*Member = nullptr;
    }

    template<class Record> static void drop(Record& record) noexcept {
        if (auto held = record.*Member) {
            if constexpr (Weak) held->release_weak();
            else held->release_strong();
        }
    }
};

template<class Record, class... Owners>
struct owned_record_element {
    static_assert(__is_trivially_copyable(Record));
    Record value;

    explicit owned_record_element(const Record& source) noexcept : value(source) {
        (Owners::retain(value), ...);
    }
    owned_record_element(const owned_record_element& other) noexcept : owned_record_element(other.value) {}
    owned_record_element(owned_record_element&& other) noexcept : value(other.value) {
        (Owners::clear(other.value), ...);
    }
    owned_record_element& operator=(owned_record_element&& other) noexcept {
        if (this != &other) {
            Record replaced = value;
            value = other.value;
            (Owners::clear(other.value), ...);
            drop(replaced);
        }
        return *this;
    }
    ~owned_record_element() { drop(value); }

private:
    static void drop(Record& record) noexcept {
        void (*const actions[])(Record&) noexcept = { Owners::template drop<Record>... };
        for (size_t i = sizeof...(Owners); i; --i) actions[i - 1](record);
    }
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
template<bool Weak = false> inline void set_owner(sequence& values, scpp::int64 index, sequence_owner value) {
    auto& slot = owner_slot(values, index);
    if (value) {
        if constexpr (Weak) value->retain_weak();
        else value->retain_strong();
    }
    auto old = slot;
    slot = value;
    if (old) {
        if constexpr (Weak) old->release_weak();
        else old->release_strong();
    }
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
