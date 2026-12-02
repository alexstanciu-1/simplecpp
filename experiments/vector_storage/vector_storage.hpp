#pragma once

#include <cstddef>
#include <cstring>

namespace scpp::experiment {

// Immutable, static lifetime. A null callback selects the trivial byte operation.
// copy must clean up its constructed prefix if it throws. move constructs into
// fresh storage and leaves live moved-from objects. erase shifts by assignment.
struct element_layout {
    std::size_t width, alignment;
    void (*copy)(std::byte*, const std::byte*, std::size_t);
    void (*move)(std::byte*, std::byte*, std::size_t) noexcept;
    void (*destroy)(std::byte*, std::size_t) noexcept;
    void (*shift_left)(std::byte*, std::size_t) noexcept;
};

class vector_storage {
public:
    explicit vector_storage(const element_layout& layout) noexcept : layout_(&layout) {}
    vector_storage(element_layout&&) = delete;
    vector_storage(const vector_storage&);
    vector_storage(vector_storage&&) noexcept;
    vector_storage& operator=(const vector_storage&);
    vector_storage& operator=(vector_storage&&);
    ~vector_storage();

    std::size_t size() const noexcept { return size_; }
    std::size_t capacity() const noexcept { return capacity_; }
    const std::byte* data() const noexcept { return data_; }
    void check_index(std::size_t index) const {
        if (index >= size_) fail_index();
    }
    // Lowered reads/writes supply the statically known element width.
    std::byte* slot(std::size_t index, std::size_t width) {
        check_index(index);
        return data_ + index * width;
    }
    const std::byte* slot(std::size_t index, std::size_t width) const {
        check_index(index);
        return data_ + index * width;
    }
    void reserve(std::size_t capacity);
    // Source is a live element of this layout, possibly in this vector.
    void append_copy(const void* source);
    // Lowering may select this only for trivially copyable elements.
    // Width is sizeof(the prepared element type), constant at the call site.
    void append_trivial(const void* source, std::size_t width) {
        if (size_ == capacity_) {
            append_copy(source);
            return;
        }
        std::memcpy(data_ + size_ * width, source, width);
        ++size_;
    }
    // A trivial snapshot supplied by lowering remains live across slow growth.
    bool try_append_spare(const void* snapshot, std::size_t width) noexcept {
        if (size_ == capacity_) return false;
        std::memcpy(data_ + size_ * width, snapshot, width);
        ++size_;
        return true;
    }
    // Trusted lowering uses this address immediately, with no intervening vector
    // access. Publish the element only after successful placement construction.
    void* fresh_slot(std::size_t width) {
        if (size_ == capacity_) grow_one();
        return data_ + size_ * width;
    }
    void finish_append() noexcept { ++size_; }
    // Cursor experiment: caller initialized this many live trivial elements.
    void publish_trivial_count(std::size_t count) noexcept { size_ = count; }
    bool remove(std::size_t index) noexcept;
    void clear() noexcept;

private:
    const element_layout* layout_;
    std::byte* data_ = nullptr;
    std::size_t size_ = 0, capacity_ = 0;

    [[noreturn]] static void fail_index();
    void require_same_layout(const vector_storage&) const;
    std::byte* allocate(std::size_t) const;
    void grow_one();
    std::size_t next_capacity() const;
    void release(std::byte*) const noexcept;
    void relocate_to(std::byte*, std::size_t) noexcept;
    void copy_into(std::byte*, const std::byte*, std::size_t) const;
    void swap_buffer(vector_storage&) noexcept;
};

}
