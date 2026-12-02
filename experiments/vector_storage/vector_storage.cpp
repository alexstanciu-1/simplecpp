#include "vector_storage.hpp"

#include <algorithm>
#include <cstring>
#include <limits>
#include <new>
#include <stdexcept>
#include <utility>

namespace scpp::experiment {

void vector_storage::fail_index() { throw std::out_of_range("sequence_index_out_of_range"); }

void vector_storage::require_same_layout(const vector_storage& other) const {
    if (layout_ != other.layout_) throw std::invalid_argument("vector element layout mismatch");
}

std::byte* vector_storage::allocate(std::size_t count) const {
    if (count > std::numeric_limits<std::ptrdiff_t>::max() / layout_->width)
        throw std::length_error("vector capacity");
    return static_cast<std::byte*>(::operator new(count * layout_->width,
                                                   std::align_val_t(layout_->alignment)));
}

void vector_storage::release(std::byte* buffer) const noexcept {
    ::operator delete(buffer, std::align_val_t(layout_->alignment));
}

void vector_storage::copy_into(std::byte* dst, const std::byte* src, std::size_t count) const {
    if (layout_->copy) layout_->copy(dst, src, count);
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
    if (size_ && layout_->destroy) layout_->destroy(data_, size_);
    size_ = 0;
}

vector_storage::~vector_storage() {
    clear();
    release(data_);
}

void vector_storage::relocate_to(std::byte* buffer, std::size_t capacity) noexcept {
    if (size_) {
        if (layout_->move) layout_->move(buffer, data_, size_);
        else std::memcpy(buffer, data_, size_ * layout_->width);
        if (layout_->destroy) layout_->destroy(data_, size_);
    }
    release(data_);
    data_ = buffer;
    capacity_ = capacity;
}

void vector_storage::reserve(std::size_t capacity) {
    if (capacity > capacity_) relocate_to(allocate(capacity), capacity);
}

std::size_t vector_storage::next_capacity() const {
    const auto limit = std::numeric_limits<std::ptrdiff_t>::max() / layout_->width;
    if (size_ == limit) throw std::length_error("vector capacity");
    return size_ + std::min(limit - size_, std::max(std::size_t{1}, size_));
}

void vector_storage::grow_one() {
    reserve(next_capacity());
}

void vector_storage::append_copy(const void* source) {
    auto* src = static_cast<const std::byte*>(source);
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

bool vector_storage::remove(std::size_t index) noexcept {
    if (index >= size_) return false;
    auto* first = data_ + index * layout_->width;
    const auto suffix = size_ - index - 1;
    if (suffix) {
        if (layout_->shift_left) layout_->shift_left(first, suffix);
        else std::memmove(first, first + layout_->width, suffix * layout_->width);
    }
    --size_;
    if (layout_->destroy) layout_->destroy(data_ + size_ * layout_->width, 1);
    return true;
}

}
