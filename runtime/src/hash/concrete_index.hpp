#ifndef SCPP_DETAIL_CONCRETE_INDEX_HPP
#define SCPP_DETAIL_CONCRETE_INDEX_HPP
#include <cstring>
#include <stdexcept>
#include <utility>
#include <cstddef>
#include <cstdint>

namespace scpp::detail {
// Type-independent index mechanics. Typed recipes own key equality and entry lifetimes.
struct hash_candidate {
    std::uint32_t position;
    std::uint32_t bucket;
};
class concrete_hash_index final {
    unsigned char* controls_ = nullptr;
    void* buckets_ = nullptr;
    std::uint32_t capacity_ = 0;
    std::uint32_t size_ = 0;
    std::uint32_t deleted_ = 0;
    unsigned char width_ = 0;
    static constexpr unsigned char empty_control = 128, deleted_control = 254;
    std::uint32_t home(std::uint64_t hash) const noexcept {
        if ((capacity_ & (capacity_ - 1)) == 0) return static_cast<std::uint32_t>(hash) & (capacity_ - 1);
        return static_cast<std::uint32_t>(hash % capacity_);
    }
public:
    concrete_hash_index() noexcept = default;
    concrete_hash_index(std::uint32_t capacity, std::size_t physical_count);
    concrete_hash_index(const concrete_hash_index&) = delete;
    concrete_hash_index& operator=(const concrete_hash_index&) = delete;
    ~concrete_hash_index();
    void swap(concrete_hash_index& other) noexcept;
    std::uint32_t capacity() const noexcept { return capacity_; }
    std::uint32_t size() const noexcept { return size_; }
    std::uint32_t deleted() const noexcept { return deleted_; }
    unsigned index_bytes() const noexcept { return width_; }
    bool holds(std::size_t physical_count) const noexcept {
        return width_ == 4 || (width_ == 2 && physical_count <= 65536) || (width_ == 1 && physical_count <= 256);
    }
    hash_candidate next(std::uint64_t hash, std::uint32_t& offset) const noexcept;
    void add(std::uint64_t hash, std::uint32_t position) noexcept;
    void erase(std::uint32_t bucket) noexcept;
};
inline concrete_hash_index::concrete_hash_index(std::uint32_t capacity, std::size_t physical_count)
    : capacity_(capacity), width_(physical_count <= 256 ? 1 : physical_count <= 65536 ? 2 : 4) {
    if (capacity > static_cast<std::size_t>(PTRDIFF_MAX) / width_) throw std::length_error("hash_index_capacity_limit");
    controls_ = new unsigned char[capacity];
    try { buckets_ = ::operator new(static_cast<std::size_t>(capacity) * width_); }
    catch (...) { delete[] controls_; throw; }
    std::memset(controls_, empty_control, capacity);
}
inline concrete_hash_index::~concrete_hash_index() { delete[] controls_; ::operator delete(buckets_); }
inline void concrete_hash_index::swap(concrete_hash_index& other) noexcept {
    std::swap(controls_, other.controls_); std::swap(buckets_, other.buckets_);
    std::swap(capacity_, other.capacity_); std::swap(size_, other.size_);
    std::swap(deleted_, other.deleted_); std::swap(width_, other.width_);
}
inline hash_candidate concrete_hash_index::next(std::uint64_t hash, std::uint32_t& offset) const noexcept {
    if (!capacity_) return {UINT32_MAX, 0};
    const auto start = std::uint64_t(home(hash)) + offset;
    auto bucket = static_cast<std::uint32_t>(start < capacity_ ? start : start - capacity_);
    while (offset < capacity_) {
        ++offset;
        const auto control = controls_[bucket];
        if (control == empty_control) { offset = capacity_; break; }
        if (control == (hash >> 57)) {
            const std::uint32_t position = width_ == 1 ? static_cast<const std::uint8_t*>(buckets_)[bucket]
                : width_ == 2 ? static_cast<const std::uint16_t*>(buckets_)[bucket] : static_cast<const std::uint32_t*>(buckets_)[bucket];
            return {position, bucket};
        }
        if (++bucket == capacity_) bucket = 0;
    }
    return {UINT32_MAX, 0};
}
inline void concrete_hash_index::add(std::uint64_t hash, std::uint32_t position) noexcept {
    auto bucket = home(hash);
    while (controls_[bucket] < 128) { if (++bucket == capacity_) bucket = 0; }
    if (controls_[bucket] == deleted_control) --deleted_;
    controls_[bucket] = static_cast<unsigned char>(hash >> 57);
    if (width_ == 1) static_cast<std::uint8_t*>(buckets_)[bucket] = static_cast<std::uint8_t>(position);
    else if (width_ == 2) static_cast<std::uint16_t*>(buckets_)[bucket] = static_cast<std::uint16_t>(position);
    else static_cast<std::uint32_t*>(buckets_)[bucket] = position;
    ++size_;
}
inline void concrete_hash_index::erase(std::uint32_t bucket) noexcept {
    controls_[bucket] = deleted_control;
    --size_; ++deleted_;
}
std::uint64_t hash_pointer(const void* key) noexcept;
std::uint64_t hash_integer(std::int64_t key) noexcept;
std::uint64_t hash_string_bytes(const char* bytes, std::size_t size) noexcept;
}
#endif
