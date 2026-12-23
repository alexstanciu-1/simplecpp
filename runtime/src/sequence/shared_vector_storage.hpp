#ifndef SCPP_DETAIL_SHARED_VECTOR_STORAGE_HPP
#define SCPP_DETAIL_SHARED_VECTOR_STORAGE_HPP

#include "collection_operations.hpp"
#include <stddef.h>
#include <stdint.h>

namespace scpp::detail {

inline size_t vector_capacity_limit(size_t width) noexcept { return static_cast<size_t>(PTRDIFF_MAX) / width; }

struct vector_cursor_access;

// Immutable, static lifetime. A null callback selects the trivial byte operation.
// copy must clean up its constructed prefix if it throws. move constructs into
// fresh storage and leaves live moved-from objects. erase shifts by assignment.
struct element_layout {
    size_t width, alignment;
    void (*copy)(const element_layout*, unsigned char*, const unsigned char*, size_t);
    void (*move)(const element_layout*, unsigned char*, unsigned char*, size_t) noexcept;
    void (*destroy)(const element_layout*, unsigned char*, size_t) noexcept;
    void (*shift_left)(const element_layout*, unsigned char*, size_t) noexcept;
    // Discard physical storage without retiring a transferred logical value.
    void (*release)(const element_layout*, unsigned char*, size_t, bool) noexcept = nullptr;

    void discard(unsigned char* data, size_t count, bool assigning = false) const noexcept {
        if (release) release(this, data, count, assigning);
        else if (destroy) destroy(this, data, count);
    }
};

static_assert(sizeof(element_layout) == 7 * sizeof(void*));

class vector_storage {
public:
    explicit vector_storage(const element_layout& layout) noexcept : layout_(&layout) {}
    vector_storage(element_layout&&) = delete;
    vector_storage(const vector_storage&);
    vector_storage(vector_storage&&) noexcept;
    vector_storage& operator=(const vector_storage&);
    vector_storage& operator=(vector_storage&&);
    ~vector_storage();

    size_t element_width() const noexcept { return layout_->width; }
    size_t size() const noexcept { return size_; }
    size_t capacity() const noexcept { return capacity_; }
    const unsigned char* data() const noexcept { return data_; }
    void check_index(uint64_t index) const {
        if (index >= size_) fail_index();
    }
    // Lowered reads/writes supply the statically known element width.
    unsigned char* slot(uint64_t index, size_t width) {
        check_index(index);
        return data_ + static_cast<size_t>(index) * width;
    }
    const unsigned char* slot(uint64_t index, size_t width) const {
        check_index(index);
        return data_ + static_cast<size_t>(index) * width;
    }
    // Source counts are signed. Check byte limits before the provider's 32-bit count limit.
    void checked_reserve(int64_t count) { reserve(checked_count(count, "negative_vector_capacity")); }
    void checked_resize(int64_t count, const void* fill) { resize(checked_count(count, "negative_vector_size"), fill); }
    void reserve(uint64_t capacity);
    void compact(uint64_t requested);
    void resize(uint64_t requested, const void* fill);
    // Source is a live element of this layout, possibly in this vector.
    void append_copy(const void* source);
    // Lowering may select this only for trivially copyable elements.
    // Width is sizeof(the prepared element type), constant at the call site.
    void append_trivial(const void* source, size_t width) {
        if (size_ == capacity_) {
            append_copy(source);
            return;
        }
        __builtin_memcpy(data_ + size_ * width, source, width);
        ++size_;
    }
    // A trivial snapshot supplied by lowering remains live across slow growth.
    bool try_append_spare(const void* snapshot, size_t width) noexcept {
        if (size_ == capacity_) return false;
        __builtin_memcpy(data_ + size_ * width, snapshot, width);
        ++size_;
        return true;
    }
    // Trusted lowering uses this address immediately, with no intervening vector
    // access. Publish the element only after successful placement construction.
    void* fresh_slot(size_t width) {
        if (size_ == capacity_) grow_one();
        return data_ + size_ * width;
    }
    void finish_append() noexcept { ++size_; }
    // Cursor experiment: caller initialized this many live trivial elements.
    void publish_trivial_count(uint32_t count) noexcept { size_ = count; }
    bool remove(uint64_t index) noexcept;
    void clear() noexcept;

private:
    friend struct llvm_sequence_layout_check;
    friend struct buffer_range_access;
    uint64_t checked_count(int64_t count, const char* error) const {
        if (count < 0) collection_value_error(error);
        const auto n = static_cast<uint64_t>(count);
        if (n > vector_capacity_limit(layout_->width)) collection_length("vector_capacity_out_of_range");
        return n;
    }

    const element_layout* layout_;
    unsigned char* data_ = nullptr;
    uint32_t size_ = 0, capacity_ = 0;

    [[noreturn]] static void fail_index();
    void require_same_layout(const vector_storage&) const;
    unsigned char* allocate(size_t) const;
    void grow_one();
    uint32_t next_capacity() const;
    void release(unsigned char*) const noexcept;
    void relocate_to(unsigned char*, uint32_t) noexcept;
    void copy_into(unsigned char*, const unsigned char*, size_t) const;
    void swap_buffer(vector_storage&) noexcept;
};

}

#endif
