#ifndef SCPP_DETAIL_CONCRETE_INDEX_HPP
#define SCPP_DETAIL_CONCRETE_INDEX_HPP
#include <stdint.h>
#include <stddef.h>

namespace scpp::detail {
// Type-independent index mechanics. Typed recipes own key equality and entry lifetimes.
struct hash_candidate {
    uint32_t position;
    uint32_t bucket;
};
class concrete_hash_index final {
    unsigned char* controls_ = nullptr;
    void* buckets_ = nullptr;
    uint32_t capacity_ = 0;
    uint32_t size_ = 0;
    uint32_t deleted_ = 0;
    unsigned char width_ = 0;
    static constexpr unsigned char empty_control = 128, deleted_control = 254;
    uint32_t home(uint64_t hash) const noexcept {
        if ((capacity_ & (capacity_ - 1)) == 0) return static_cast<uint32_t>(hash) & (capacity_ - 1);
        return static_cast<uint32_t>(hash % capacity_);
    }
public:
    concrete_hash_index() noexcept = default;
    concrete_hash_index(uint32_t capacity, size_t physical_count);
    concrete_hash_index(const concrete_hash_index&) = delete;
    concrete_hash_index& operator=(const concrete_hash_index&) = delete;
    ~concrete_hash_index();
    void swap(concrete_hash_index& other) noexcept;
    uint32_t capacity() const noexcept { return capacity_; }
    uint32_t size() const noexcept { return size_; }
    uint32_t deleted() const noexcept { return deleted_; }
    unsigned index_bytes() const noexcept { return width_; }
    bool holds(size_t physical_count) const noexcept {
        return width_ == 4 || (width_ == 2 && physical_count <= 65536) || (width_ == 1 && physical_count <= 256);
    }
    hash_candidate next(uint64_t hash, uint32_t& offset) const noexcept;
    void add(uint64_t hash, uint32_t position) noexcept;
    void erase(uint32_t bucket) noexcept;
};
uint64_t hash_pointer(const void* key) noexcept;
uint64_t hash_integer(int64_t key) noexcept;
uint64_t hash_string_bytes(const char* bytes, size_t size) noexcept;
}
#endif
