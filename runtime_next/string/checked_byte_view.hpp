#pragma once
#include <cstring>
#include "../../boot.hpp"
#include <scpp/string.hpp>

namespace scpp::detail {
// The compiler keeps the lvalue owner stable for the lifetime of every subview.
class checked_byte_view final {
    friend class scpp::string;
    const char* const bytes_;
    const int64_t size_;
    checked_byte_view(const char* bytes, int64_t size) noexcept : bytes_(bytes), size_(size) {}
    [[noreturn]] static void invalid_index() { scpp_ir::buffer_failure(4); }
public:
    checked_byte_view(const checked_byte_view&) = delete;
    // Dense buffer allocation bounds live by PTRDIFF_MAX. Keep empty slicing valid for null storage.
    static checked_byte_view initialized(const unsigned char* data, uint64_t live) noexcept {
        return checked_byte_view(live ? reinterpret_cast<const char*>(data) : "", static_cast<int64_t>(live));
    }
    const char* data() const noexcept { return bytes_; }
    int64_t size() const noexcept { return size_; }
    uint8_t read(int64_t index) const {
        if (index < 0 || index >= size_) invalid_index();
        return static_cast<uint8_t>(bytes_[index]);
    }
    int64_t find(uint8_t needle, int64_t start) const {
        if (start < 0 || start > size_) invalid_index();
        if (start == size_) return size_;
        auto hit = static_cast<const char*>(std::memchr(bytes_ + start, needle, size_ - start));
        return hit ? hit - bytes_ : size_;
    }
    bool matches(const checked_byte_view& needle, int64_t start) const {
        if (start < 0 || start > size_) invalid_index();
        return needle.size_ <= size_ - start &&
            (!needle.size_ || !std::memcmp(bytes_ + start, needle.bytes_, needle.size_));
    }
    checked_byte_view slice(int64_t start, int64_t count) const {
        if (start < 0 || start > size_ || count < 0 || count > size_ - start) invalid_index();
        return checked_byte_view(bytes_ + start, count);
    }
};
}

inline scpp::detail::checked_byte_view scpp::string::checked_bytes() const & {
    return detail::checked_byte_view(data(), size());
}
