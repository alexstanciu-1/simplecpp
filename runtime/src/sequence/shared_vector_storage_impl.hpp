#pragma once

#include "shared_vector_storage.hpp"
#include "vector_buffer.hpp"

#include <algorithm>
#include <cstdint>
#include <cstring>
#include <limits>
#include <new>
#include <stdexcept>
#include <utility>

namespace scpp::detail {

void vector_storage::fail_index() { throw std::out_of_range("sequence_index_out_of_range"); }

void vector_storage::require_same_layout(const vector_storage& other) const {
    if (layout_ != other.layout_) throw std::invalid_argument("vector element layout mismatch");
}

unsigned char* vector_storage::allocate(std::size_t count) const {
    if (count > UINT32_MAX) throw std::length_error("vector_too_large");
    return vector_allocate(count, layout_->width, layout_->alignment);
}

void vector_storage::release(unsigned char* buffer) const noexcept {
    vector_deallocate(buffer, layout_->alignment);
}

void vector_storage::copy_into(unsigned char* dst, const unsigned char* src, std::size_t count) const {
    if (layout_->copy) layout_->copy(layout_, dst, src, count);
    else std::memcpy(dst, src, count * layout_->width);
}

void vector_storage::swap_buffer(vector_storage& other) noexcept {
    std::swap(data_, other.data_);
    std::swap(size_, other.size_);
    std::swap(capacity_, other.capacity_);
}

vector_storage::vector_storage(vector_storage&& other) noexcept : vector_storage(*other.layout_) {
    swap_buffer(other);
}

vector_storage::vector_storage(const vector_storage& other) : vector_storage(*other.layout_) {
    if (!other.size_) return;
    auto* buffer = allocate(other.size_);
    try {
        copy_into(buffer, other.data_, other.size_);
    } catch (...) {
        release(buffer);
        throw;
    }
    data_ = buffer;
    capacity_ = size_ = other.size_;
}

vector_storage& vector_storage::operator=(const vector_storage& other) {
    require_same_layout(other);
    if (this != &other) {
        vector_storage copy(other);
        swap_buffer(copy);
    }
    return *this;
}

vector_storage& vector_storage::operator=(vector_storage&& other) {
    require_same_layout(other);
    if (this != &other) {
        vector_storage incoming(std::move(other));
        swap_buffer(incoming);
    }
    return *this;
}

void vector_storage::clear() noexcept {
    if (size_ && layout_->destroy) layout_->destroy(layout_, data_, size_);
    size_ = 0;
}

vector_storage::~vector_storage() {
    clear();
    release(data_);
}

// Mid-sized growth copies feed the next appends immediately. Constant blocks
// keep Clang's ordinary loads and stores on this path. Delegate large copies.
static void copy_relocated_bytes(unsigned char* dst, const unsigned char* src, std::size_t bytes) noexcept {
    if (bytes <= 1024 * 1024) {
        while (bytes >= 64) {
            std::memcpy(dst, src, 64);
            dst += 64;
            src += 64;
            bytes -= 64;
        }
    }
    std::memcpy(dst, src, bytes);
}

void vector_storage::relocate_to(unsigned char* buffer, std::uint32_t capacity) noexcept {
    if (size_) {
        if (layout_->move) layout_->move(layout_, buffer, data_, size_);
        else copy_relocated_bytes(buffer, data_, size_ * layout_->width);
        if (layout_->destroy) layout_->destroy(layout_, data_, size_);
    }
    release(data_);
    data_ = buffer;
    capacity_ = capacity;
}

void vector_storage::reserve(std::uint64_t capacity) {
    if (capacity <= capacity_) return;
    if (capacity > UINT32_MAX) throw std::length_error("vector_too_large");
    auto* buffer = allocate(capacity);
    relocate_to(buffer, static_cast<std::uint32_t>(capacity));
}

void vector_storage::compact(std::uint64_t requested) {
    if (requested > UINT32_MAX) throw std::length_error("vector_too_large");
    const auto capacity = std::max<std::size_t>(requested, size_);
    if (capacity != capacity_) {
        auto* buffer = allocate(capacity);
        relocate_to(buffer, static_cast<std::uint32_t>(capacity));
    }
}

void vector_storage::resize(std::uint64_t requested, const void* fill) {
    if (requested > UINT32_MAX) throw std::length_error("vector_too_large");
    const auto width = layout_->width;
    if (requested <= size_) {
        if (requested < size_ && layout_->destroy)
            layout_->destroy(layout_, data_ + requested * width, size_ - requested);
        size_ = static_cast<std::uint32_t>(requested);
        return;
    }
    const bool grow = requested > capacity_;
    auto* buffer = grow ? allocate(requested) : data_;
    std::size_t end = size_;
    try {
        // Finish reading a possibly aliased fill before relocating the prefix.
        for (; end < requested; ++end)
            copy_into(buffer + end * width, static_cast<const unsigned char*>(fill), 1);
    } catch (...) {
        if (end > size_ && layout_->destroy)
            layout_->destroy(layout_, buffer + size_ * width, end - size_);
        if (grow) release(buffer);
        throw;
    }
    if (grow) relocate_to(buffer, static_cast<std::uint32_t>(requested));
    size_ = static_cast<std::uint32_t>(requested);
}

std::uint32_t vector_storage::next_capacity() const {
    if (size_ == UINT32_MAX) throw std::length_error("vector_too_large");
    const auto next = vector_growth(capacity_, static_cast<std::size_t>(size_) + 1, layout_->width);
    return static_cast<std::uint32_t>(std::min<std::size_t>(UINT32_MAX, next));
}

void vector_storage::grow_one() {
    reserve(next_capacity());
}

void vector_storage::append_copy(const void* source) {
    auto* src = static_cast<const unsigned char*>(source);
    if (size_ < capacity_) {
        copy_into(data_ + size_ * layout_->width, src, 1);
    } else {
        const auto next = next_capacity();
        auto* buffer = allocate(next);
        try {
            // An aliased source is still live in the old allocation here.
            copy_into(buffer + size_ * layout_->width, src, 1);
        } catch (...) {
            release(buffer);
            throw;
        }
        relocate_to(buffer, next);
    }
    ++size_;
}

bool vector_storage::remove(std::uint64_t index) noexcept {
    if (index >= size_) return false;
    auto* first = data_ + index * layout_->width;
    const auto suffix = size_ - index - 1;
    if (suffix) {
        if (layout_->shift_left) layout_->shift_left(layout_, first, suffix);
        else std::memmove(first, first + layout_->width, suffix * layout_->width);
    }
    --size_;
    if (layout_->destroy) layout_->destroy(layout_, data_ + size_ * layout_->width, 1);
    return true;
}

}
