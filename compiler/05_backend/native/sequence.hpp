#ifndef SCPP_IR_SEQUENCE_HPP
#define SCPP_IR_SEQUENCE_HPP
#include <scpp/detail/vector_application_storage.hpp>
#include <scpp/vectors.hpp>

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
