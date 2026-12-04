#ifndef SCPP_DETAIL_TRIVIAL_APPEND_CURSOR_HPP
#define SCPP_DETAIL_TRIVIAL_APPEND_CURSOR_HPP

#ifndef SCPP_DETAIL_SHARED_VECTOR_STORAGE_HPP
#include "shared_vector_storage.hpp"
#endif
#include "collection_operations.hpp"

namespace scpp::detail {

// Private native lowering for an exclusively accessed vector of trivial records.
// Width is sizeof(the prepared element), known at the call site. The storage and
// its element descriptor outlive the cursor. No other access may relocate it.
template<size_t Width>
class trivial_append_cursor {
    static_assert(Width > 0);
public:
    explicit trivial_append_cursor(vector_storage& target) noexcept
        : target_(target), used_(target.size()) {
        reload();
    }
    trivial_append_cursor(const trivial_append_cursor&) = delete;
    trivial_append_cursor& operator=(const trivial_append_cursor&) = delete;
    ~trivial_append_cursor() { target_.publish_trivial_count(static_cast<uint32_t>(used_)); }

    [[gnu::always_inline]] void append_from_index(uint64_t index) {
        if (index >= used_) collection_bounds("sequence_index_out_of_range");
        payload snapshot;
        __builtin_memcpy(&snapshot, base_ + static_cast<size_t>(index) * Width, Width);
        if (write_ == limit_) {
            target_.publish_trivial_count(static_cast<uint32_t>(used_));
            append_full(target_, snapshot);
            base_ = const_cast<unsigned char*>(target_.data());
            write_ = base_ + (used_ + 1) * Width;
            limit_ = base_ + target_.capacity() * Width;
        } else {
            __builtin_memcpy(write_, &snapshot, Width);
            write_ += Width;
        }
        ++used_;
    }
private:
    vector_storage& target_;
    struct payload { unsigned char bytes[Width]; };
    [[gnu::noinline]] static void append_full(vector_storage& target, payload value) {
        __builtin_memcpy(target.fresh_slot(Width), &value, Width);
        target.finish_append();
    }
    size_t used_;
    unsigned char* base_;
    unsigned char* write_;
    unsigned char* limit_;
    void reload() noexcept {
        base_ = const_cast<unsigned char*>(target_.data());
        write_ = base_ ? base_ + static_cast<size_t>(used_) * Width : nullptr;
        limit_ = base_ ? base_ + target_.capacity() * Width : nullptr;
    }
};

// Only providers with the matching dense-storage contract grant this access.
struct vector_cursor_access {
    template<class Key, class Vector>
    static const Key* position_data(const Vector& vector) noexcept {
        static_assert(__is_same(Key, decltype(vector.at(int64_t{}))));
        return reinterpret_cast<const Key*>(vector.storage_.data());
    }

    template<class Vector>
    static auto borrow(Vector& vector) noexcept {
        using element = __remove_reference_t(decltype(vector.iteration_reference(0)));
        static_assert(__is_trivially_copyable(element));
        return trivial_append_cursor<sizeof(element)>(vector.storage_);
    }
};

}
#endif
