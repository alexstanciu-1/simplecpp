// Included once by generated hash.cpp. Native-width buckets need no typed table instantiations.
#include "concrete_index.hpp"
#include "hash_index.hpp"
#include "../sequence/collection_operations.hpp"
#include "hash_storage.hpp"
#include <cstring>
#include <functional>
#include <string_view>
#include <stdexcept>
#include <utility>

namespace scpp::detail {
concrete_hash_index::concrete_hash_index(std::uint32_t capacity, std::size_t physical_count)
    : capacity_(capacity), width_(physical_count <= 256 ? 1 : physical_count <= 65536 ? 2 : 4) {
    if (capacity > static_cast<std::size_t>(PTRDIFF_MAX) / width_) throw std::length_error("hash_index_capacity_limit");
    controls_ = new unsigned char[capacity];
    try { buckets_ = ::operator new(static_cast<std::size_t>(capacity) * width_); }
    catch (...) { delete[] controls_; throw; }
    std::memset(controls_, empty_control, capacity);
}
concrete_hash_index::~concrete_hash_index() { delete[] controls_; ::operator delete(buckets_); }
void concrete_hash_index::swap(concrete_hash_index& other) noexcept {
    std::swap(controls_, other.controls_); std::swap(buckets_, other.buckets_);
    std::swap(capacity_, other.capacity_); std::swap(size_, other.size_);
    std::swap(deleted_, other.deleted_); std::swap(width_, other.width_);
}
hash_candidate concrete_hash_index::next(std::uint64_t hash, std::uint32_t& offset) const noexcept {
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
void concrete_hash_index::add(std::uint64_t hash, std::uint32_t position) noexcept {
    auto bucket = home(hash);
    while (controls_[bucket] < 128) { if (++bucket == capacity_) bucket = 0; }
    if (controls_[bucket] == deleted_control) --deleted_;
    controls_[bucket] = static_cast<unsigned char>(hash >> 57);
    if (width_ == 1) static_cast<std::uint8_t*>(buckets_)[bucket] = static_cast<std::uint8_t>(position);
    else if (width_ == 2) static_cast<std::uint16_t*>(buckets_)[bucket] = static_cast<std::uint16_t>(position);
    else static_cast<std::uint32_t*>(buckets_)[bucket] = position;
    ++size_;
}
void concrete_hash_index::erase(std::uint32_t bucket) noexcept {
    controls_[bucket] = deleted_control;
    --size_; ++deleted_;
}

void hash_storage::deallocate(void* ptr) noexcept {
    if (layout.alignment > __STDCPP_DEFAULT_NEW_ALIGNMENT__)
        ::operator delete(ptr, static_cast<std::align_val_t>(layout.alignment));
    else ::operator delete(ptr);
}
hash_storage::hash_storage(const hash_storage& other) : layout(other.layout) {
    try {
        reserve(other.used);
        used = other.used;
        for (std::size_t i=0; i<used; ++i) if (other.live[i]) {
            layout.copy(slot(i), other.slot(i));
            live[i]=1;
            ++live_size;
        }
        if (live_size) rehash(checked_capacity(std::uint64_t(used)*2),used);
    } catch (...) { release(); throw; }
}
hash_storage::hash_storage(hash_storage&& other) noexcept : layout(other.layout) { swap(other); }
hash_storage& hash_storage::operator=(const hash_storage& other) {
    if (this != &other) { hash_storage copy(other); swap(copy); }
    return *this;
}
hash_storage& hash_storage::operator=(hash_storage&& other) noexcept {
    if (this != &other) { clear(); swap(other); }
    return *this;
}
hash_storage::~hash_storage() { release(); }
void hash_storage::release() noexcept {
    for (std::size_t i=0; i<used; ++i) if (live[i]) layout.destroy(slot(i));
    deallocate(data); ::operator delete(live);
}
void hash_storage::swap(hash_storage& other) noexcept {
    std::swap(data,other.data); std::swap(live,other.live);
    std::swap(used,other.used); std::swap(capacity,other.capacity);
    std::swap(live_size,other.live_size); index.swap(other.index);
}
void hash_storage::insert(void* key, void* value, std::uint64_t hash) {
    if (used >= UINT32_MAX) throw std::length_error("hash_physical_entry_limit");
    reserve(used+1);
    const auto buckets=index.capacity();
    if (!buckets || std::uint64_t(index.size())+index.deleted() >= std::uint64_t(buckets)*3/4 || !index.holds(used+1)) {
        const auto next=!buckets ? 4 : index.size() >= buckets/2 ? checked_capacity(std::uint64_t(buckets)*2) : buckets;
        rehash(next,used+1);
    }
    layout.construct(slot(used),key,value);
    live[used]=1;
    index.add(hash,static_cast<std::uint32_t>(used));
    ++used; ++live_size;
}
void hash_storage::erase(hash_candidate hit) noexcept {
    index.erase(hit.bucket);
    layout.destroy(slot(hit.position));
    live[hit.position]=0;
    --live_size;
}
std::uint32_t hash_storage::checked_capacity(std::uint64_t count) {
    if (count > UINT32_MAX) throw std::length_error("hash_index_capacity_limit");
    return static_cast<std::uint32_t>(count);
}
void hash_storage::clear() noexcept { hash_storage empty(layout); swap(empty); }
void hash_storage::reserve(std::size_t required) {
    if (required<=capacity) return;
    const auto limit=static_cast<std::size_t>(PTRDIFF_MAX)/layout.stride;
    if (required>limit) throw std::length_error("hash_physical_entry_limit");
    auto count=capacity ? (capacity>limit/2 ? limit : capacity*2) : (limit<4 ? limit : 4);
    if (count<required) count=required;
    auto* next=static_cast<unsigned char*>(layout.alignment>__STDCPP_DEFAULT_NEW_ALIGNMENT__
        ? ::operator new(count*layout.stride,static_cast<std::align_val_t>(layout.alignment))
        : ::operator new(count*layout.stride));
    unsigned char* next_live;
    try { next_live=static_cast<unsigned char*>(::operator new(count)); }
    catch (...) { deallocate(next); throw; }
    if (used) {
        std::memcpy(next_live,live,used);
        layout.relocate(next,data,live,used);
    }
    std::memset(next_live+used,0,count-used);
    deallocate(data); ::operator delete(live);
    data=next; live=next_live; capacity=count;
}
void hash_storage::reserve_entries(std::size_t expected) {
    if (expected <= live_size) return;
    const auto additional = expected - live_size;
    if (additional > UINT32_MAX - used) throw std::length_error("hash_reserve_size_limit");
    const auto physical = used + additional;
    const auto buckets = index.capacity();
    const auto occupied = std::uint64_t(expected) + index.deleted();
    reserve(physical);
    if (index.holds(physical) && occupied <= std::uint64_t(buckets) * 3 / 4) return;
    const auto requested = static_cast<std::uint32_t>(expected * 2);
    rehash(buckets >= requested && buckets >= 4 ? buckets : requested >= 4 ? requested : 4, physical);
}
void hash_storage::rehash(std::uint32_t buckets,std::size_t count) {
    concrete_hash_index fresh(buckets,count);
    for (std::size_t i=0;i<used;++i) if (live[i])
        fresh.add(layout.hash(slot(i)),static_cast<std::uint32_t>(i));
    index.swap(fresh);
}

std::uint64_t hash_pointer(const void* key) noexcept { return hash_detail::mix64(static_cast<std::uint64_t>(reinterpret_cast<std::uintptr_t>(key))); }
std::uint64_t hash_integer(std::int64_t key) noexcept { return hash_detail::mix64(static_cast<std::uint64_t>(key)); }
std::uint64_t hash_string_bytes(const char* bytes, std::size_t size) noexcept {
    return hash_detail::mix64(static_cast<std::uint64_t>(std::hash<std::string_view>{}({bytes, size})));
}
}
