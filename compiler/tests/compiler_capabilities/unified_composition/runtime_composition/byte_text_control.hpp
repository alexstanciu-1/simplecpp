#pragma once
// Same count, growth, terminator and checked bulk transfer as the authored record.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "buffer_range.hpp"
#include <scpp/string.hpp>
#include <cassert>
#include <algorithm>
#include <stdexcept>
using namespace scpp_ir;

#ifdef PUBLISHED
struct Text {
    scpp::string value;
    int64_t length() const { return value.size(); }
    void clear() { value.clear(); }
    void append(const Text& src) { value.append(src.value); }
    uint8_t at(int64_t i) const { return value.checked_bytes().read(i); }
};
#else
struct Text {
    buffer_owner<uint8_t> b;
    static constexpr auto& layout = buffer_owner<uint8_t>::layout;
    int64_t length() const { return b.live ? b.live - 1 : 0; }
    int64_t slots_for(int64_t n) const {
        if (n < 0 || n >= UINT32_MAX) buffer_failure(3);
        if (!n || n < b.limit) return b.limit;
        auto next = std::max<int64_t>(16, int64_t(b.limit) * 2);
        return std::max(n+1, std::min<int64_t>(UINT32_MAX, next));
    }
    void reserve(int64_t n) {
        if (n >= 0 && n < b.limit) return;
        buffer_grow(layout, b, slots_for(n));
    }
    void clear() { buffer_truncate(layout, b, 0); }
    void push(uint8_t v) {
        auto n = length();
        reserve(n+1);
        buffer_truncate(layout, b, n);
        buffer_append(layout, b, &v);
        uint8_t zero = 0;
        buffer_append(layout, b, &zero);
    }
    uint8_t at(int64_t i) const {
        if (i < 0 || i >= length()) buffer_failure(1);
        return b.data[i];
    }
    void append(const Text& src) {
        auto n = src.length(), old = length();
        if (!n) return;
        buffer_copy_from(layout, b, old, src.b, 0, n+1, slots_for(n+old), true);
    }
};
static_assert(sizeof(Text) == 16);
#endif
