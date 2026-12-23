#pragma once
#include "../string.hpp"
#include <new>
#include <compare>
#include <stdexcept>
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
extern "C" [[noreturn]] void scpp_byte_bounds_failure();
#endif
namespace scpp {
namespace detail { class checked_byte_view; }
// Isolated SDK only. Match the currently emitted slot reservation without aliasing legacy objects.
class alignas(@alignment@) string {
    sdk::string value;
    static_assert(sizeof(value) == @size@);
public:
    static constexpr unsigned inline_capacity = @inline_capacity@;
    string() noexcept = default;
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
    // Exception creation sites supply null-terminated static file names.
    explicit string(const char* file) : value(std::string_view(file ? file : "")) {}
#endif
    string(const char* p, int64_t n) : value(checked(p,n)) {}
    string(const char* a,int64_t n,const char* b,int64_t m) : value(checked(a,n),checked(b,m)) {}
    void append_literal(const char* p,int64_t n) { value.append_literal(p,checked(p,n).size()); }
    const char* data() const & noexcept { return value.data(); }
    const char* data() const && = delete;
    int64_t size() const { return value.size(); }
    bool empty() const { return size() == 0; }
    detail::checked_byte_view checked_bytes() const &;
    detail::checked_byte_view checked_bytes() const && = delete;
    int64_t byte_at(int64_t i) const {
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
        // Public indexing propagates a runtime guard past language catches.
        if (uint64_t(i) >= uint64_t(size())) scpp_byte_bounds_failure();
#endif
        return value.read(i);
    }
    void set_byte(int64_t i, int64_t v) {
        if (uint64_t(v)>UINT8_MAX) throw std::out_of_range("byte");
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
        if (uint64_t(i) >= uint64_t(size())) scpp_byte_bounds_failure();
#endif
        value.write(i,static_cast<uint8_t>(v));
    }
    void push(uint8_t byte) { value.push(byte); }
    void append(const string& s,int64_t start,int64_t count) { value.append(s.value,start,count); }
    void append(const string& s) { value.append(s.value); }
    int64_t compare(const string& s) const { return value.compare(s.value); }
    friend string operator+(const string& left, const string& right) { return {left.data(),left.size(),right.data(),right.size()}; }
    bool operator==(const string& other) const { return compare(other) == 0; }
    std::strong_ordering operator<=>(const string& other) const { return compare(other) <=> 0; }
private:
    static std::string_view checked(const char* p,int64_t n) {
        if (uint64_t(n)>=INT64_MAX || (n && !p)) throw std::length_error("bytes");
        return {p ? p : "",static_cast<size_t>(n)};
    }
};
static_assert(sizeof(string)==@size@ && alignof(string)==@alignment@);
namespace detail {
inline void append_literal(string& dst,const char* p,int64_t n) { dst.append_literal(p,n); }
inline string join_bytes(const char* a,int64_t n,const char* b,int64_t m) { return string(a,n,b,m); }
}
#ifndef SCPP_SDK_SCALAR_TEXT
namespace str {
inline int64_t compare_bytes(const string& a,const string& b,bool insensitive) {
    if (insensitive) throw std::logic_error("case folding outside isolated SDK");
    return a.compare(b);
}
}
#endif
}
#define SCPP_STRING_INDEX_READ_MEMBER byte_at
#define SCPP_STRING_INDEX_WRITE_MEMBER set_byte
namespace scpp::str {
string format_int64(int64_t);
string format_bool(bool);
string format_uint8(uint8_t);
string repeat(const string&,int64_t);
}
