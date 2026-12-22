#ifndef SCPP_BUFFER_RECORD_HPP
#define SCPP_BUFFER_RECORD_HPP

namespace scpp_ir {
// The compact profile is a dense sequence of 16-byte owners, in field order.
// The first member is the range ABI. Child evidence stays in static storage.
struct buffer_record_layout {
    sequence_layout range;
    const sequence_layout* const* fields;
    void (*begin)(void*) noexcept;

    static const buffer_record_layout& of(const sequence_layout* l) noexcept {
        return *reinterpret_cast<const buffer_record_layout*>(l);
    }
    static buffer_header& field(unsigned char* p) noexcept {
        return *reinterpret_cast<buffer_header*>(p);
    }
    static void destroy(const sequence_layout* l, unsigned char* p, size_t count) noexcept {
        auto fields = of(l).fields;
        while (count) {
            auto* row = p + --count * l->width;
            for (size_t offset = l->width; offset; ) {
                offset -= sizeof(buffer_header);
                buffer_drop(*fields[offset / sizeof(buffer_header)], field(row + offset));
            }
        }
    }
    static void copy(const sequence_layout* l, unsigned char* out, const unsigned char* src, size_t count) {
        const auto& layout = of(l);
        size_t live = 0;
        try {
            while (live < count) {
                const auto base = live * l->width;
                if (layout.begin) layout.begin(out + base);
                else for (size_t i = 0; i < l->width; i += sizeof(buffer_header))
                    ::new (out + base + i) buffer_header{};
                // Every member is now an empty, destructible owner, including the unfilled suffix.
                ++live;
                for (size_t i = 0; i < l->width; i += sizeof(buffer_header)) {
                    const auto& from = *reinterpret_cast<const buffer_header*>(src + base + i);
                    field(out + base + i) = buffer_copy(*layout.fields[i / sizeof(buffer_header)], from);
                }
            }
        } catch (...) {
            destroy(l, out, live);
            throw;
        }
    }
    static void move(const sequence_layout* l, unsigned char* out, unsigned char* src, size_t count) noexcept {
        const auto start = of(l).begin;
        for (size_t row = 0; row < count; ++row, out += l->width, src += l->width) {
            if (start) start(out);
            for (size_t i = 0; i < l->width; i += sizeof(buffer_header)) {
                if (start) field(out + i) = field(src + i);
                else ::new (out + i) buffer_header(field(src + i));
                field(src + i) = {};
            }
        }
    }
    static void shift(const sequence_layout* l, unsigned char* p, size_t suffix) noexcept {
        const auto fields = of(l).fields;
        for (size_t row = 0; row < suffix; ++row, p += l->width)
            for (size_t i = 0; i < l->width; i += sizeof(buffer_header))
                buffer_replace(*fields[i / sizeof(buffer_header)], field(p + i), field(p + l->width + i));
    }
};
static_assert(__is_standard_layout(buffer_record_layout) && offsetof(buffer_record_layout, range) == 0);
static_assert(offsetof(buffer_record_layout, fields) == 48 && offsetof(buffer_record_layout, begin) == 56);
}
#endif
