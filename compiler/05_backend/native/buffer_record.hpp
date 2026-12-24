#ifndef SCPP_BUFFER_RECORD_HPP
#define SCPP_BUFFER_RECORD_HPP
#ifndef SCPP_PRIVATE_SPARSE_OWNER
#include "sparse_owner.hpp"
#endif

namespace scpp_ir {
// The typed shell starts enclosing C++ object lifetimes. Ordinary fields then
// use the same fresh-slot contract as raw LLVM storage.
template<class T> inline void end_default(T& field) noexcept { field.~T(); }

struct record_field {
    size_t offset;
    const sequence_layout* child;
    size_t counter_bits;
    size_t extent;

    // A tagged member records its case number in extent. The first entry
    // always supplies the ordinary word containing the discriminant.
    static constexpr size_t tagged = 1;
    static constexpr size_t sparse_owner = 2;
    bool active(const unsigned char* row, size_t tag_offset) const noexcept {
        if (counter_bits != tagged) return true;
        uint64_t tag;
        __builtin_memcpy(&tag, row + tag_offset, sizeof(tag));
        return tag == extent;
    }

    template<class Count> void copy_owner(unsigned char* dst, const unsigned char* src) const {
        if (extent) return inline_access<Count>(*child, dst, extent).copy(src);
        using header = basic_buffer_header<Count>;
        auto next = buffer_copy(*child, *reinterpret_cast<const header*>(src));
        __builtin_memcpy(dst, &next, sizeof(next));
    }
    template<class Count> void move_owner(unsigned char* dst, unsigned char* src) const noexcept {
        if (extent) return inline_access<Count>(*child, dst, extent).take(src);
        using header = basic_buffer_header<Count>;
        __builtin_memcpy(dst, src, sizeof(header));
        *reinterpret_cast<header*>(src) = {};
    }
    template<class Count> void drop_owner(unsigned char* p, bool retire) const noexcept {
        if (extent) return inline_access<Count>(*child, p, extent).drop(retire);
        buffer_drop(*child, *reinterpret_cast<basic_buffer_header<Count>*>(p), retire);
    }
    // A non-buffer child can have an independent live byte immediately after its payload.
    bool guarded() const noexcept { return !counter_bits && extent; }
    void copy(unsigned char* dst, const unsigned char* src) const {
        if (guarded() && !src[extent]) { dst[extent] = 0; return; }
        if (counter_bits == sparse_owner) {
            auto *owner = ::new (dst) sparse::Header{};
            sparse::assign(*owner, *child, *reinterpret_cast<const sparse::Header *>(src));
        } else if (counter_bits == 32) copy_owner<uint32_t>(dst, src);
        else if (counter_bits == 64) copy_owner<uint64_t>(dst, src);
        else if (child->copy) child->copy(child, dst, src, 1);
        else __builtin_memcpy(dst, src, child->width);
        if (guarded()) dst[extent] = 1;
    }
    void move(unsigned char* dst, unsigned char* src) const noexcept {
        if (guarded() && !src[extent]) { dst[extent] = 0; return; }
        if (counter_bits == sparse_owner) {
            auto *owner = ::new (dst) sparse::Header{};
            owner->swap(*reinterpret_cast<sparse::Header *>(src));
        } else if (counter_bits == 32) move_owner<uint32_t>(dst, src);
        else if (counter_bits == 64) move_owner<uint64_t>(dst, src);
        else buffer_relocate(*child, dst, src, 1);
        // Relocation leaves a live source shell until its caller discards the range.
        if (guarded()) dst[extent] = 1;
    }
    void drop(unsigned char* p, bool retire, bool assigning) const noexcept {
        if (guarded()) {
            if (!p[extent]) return;
            p[extent] = 0;
        }
        if (counter_bits == sparse_owner) sparse::reset(*reinterpret_cast<sparse::Header *>(p), *child, retire || assigning);
        else if (counter_bits == 32) drop_owner<uint32_t>(p, retire || assigning);
        else if (counter_bits == 64) drop_owner<uint64_t>(p, retire || assigning);
        else if (!retire) child->discard(p, 1, assigning);
        else if (child->destroy) child->destroy(child, p, 1);
    }
};

struct buffer_record_layout {
    sequence_layout range;
    const record_field* fields;
    void (*begin)(void*) noexcept;
    size_t members;
    void (*body)(const void*) noexcept = nullptr;
    bool optional = false;

    static const buffer_record_layout& of(const sequence_layout* l) noexcept {
        return *reinterpret_cast<const buffer_record_layout*>(l);
    }
    void unwind(unsigned char* row, size_t live, bool retire = false, bool assigning = false) const noexcept {
        if (optional && live) {
            // Only a present payload owns a logical lifetime, including on replacement.
            int64_t present;
            __builtin_memcpy(&present, row + fields[0].offset, sizeof(present));
            retire = (retire || assigning) && present;
            assigning = false;
        }
        if (retire && body) body(row);
        while (live) {
            const auto& f = fields[--live];
            if (f.active(row, fields[0].offset)) f.drop(row + f.offset, retire, assigning);
        }
    }
    static void destroy(const sequence_layout* l, unsigned char* p, size_t count) noexcept {
        const auto& layout = of(l);
        while (count) layout.unwind(p + --count * l->width, layout.members, true);
    }
    static void destroy_forward(const sequence_layout* l, unsigned char* p, size_t count) noexcept {
        const auto& layout = of(l);
        for (; count; --count, p += l->width) layout.unwind(p, layout.members, true);
    }
    static void release(const sequence_layout* l, unsigned char* p, size_t count, bool assigning) noexcept {
        const auto& layout = of(l);
        while (count) layout.unwind(p + --count * l->width, layout.members, false, assigning);
    }
    static void copy(const sequence_layout* l, unsigned char* out, const unsigned char* src, size_t count) {
        const auto& layout = of(l);
        size_t rows = 0, live = 0;
        try {
            for (; rows < count; ++rows) {
                const auto base = rows * l->width;
                if (layout.begin) layout.begin(out + base);
                for (live = 0; live < layout.members; ++live) {
                    const auto& f = layout.fields[live];
                    if (f.active(src + base, layout.fields[0].offset))
                        f.copy(out + base + f.offset, src + base + f.offset);
                }
            }
        } catch (...) {
            layout.unwind(out + rows * l->width, live);
            release(l, out, rows, false);
            throw;
        }
    }
    static void move(const sequence_layout* l, unsigned char* out, unsigned char* src, size_t count) noexcept {
        const auto& layout = of(l);
        for (; count; --count, out += l->width, src += l->width) {
            if (layout.begin) layout.begin(out);
            for (size_t i = 0; i < layout.members; ++i) {
                const auto& f = layout.fields[i];
                if (f.active(src, layout.fields[0].offset)) f.move(out + f.offset, src + f.offset);
            }
        }
    }
    static void shift(const sequence_layout* l, unsigned char* p, size_t suffix) noexcept {
        // Leave the moved-from tail live for the caller's truncate.
        bool first = true;
        for (; suffix; --suffix, p += l->width) {
            of(l).unwind(p, of(l).members, first);
            first = false;
            move(l, p, p + l->width, 1);
        }
    }
};
static_assert(__is_standard_layout(buffer_record_layout) && offsetof(buffer_record_layout, range) == 0);
static_assert(offsetof(buffer_record_layout, fields) == 56 && offsetof(buffer_record_layout, begin) == 64);
static_assert(offsetof(buffer_record_layout, members) == 72 && sizeof(record_field) == 32);
}
#endif
