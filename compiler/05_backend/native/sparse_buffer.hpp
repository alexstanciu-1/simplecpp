#ifndef SCPP_SPARSE_BUFFER_HPP
#define SCPP_SPARSE_BUFFER_HPP
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
#include "buffer_record.hpp"
#include <memory>

namespace sparse {
    using scpp_ir::buffer_header;
    using scpp_ir::buffer_record_layout;

    static_assert(offsetof(scpp_ir::record_field, offset) == 0 && offsetof(scpp_ir::record_field, child) == 8);
    static_assert(offsetof(Layout, copy) == 16);

    inline void erase(Header &owner, const Layout &layout, uint64_t index) {
        if (control(owner, index) >= empty) buffer_failure(1);
        retire_at(owner, layout, static_cast<uint32_t>(index), deleted, true);
    }

    // Only the prepared plain product operation supplies individual member addresses.
    inline void construct_fields(Header &owner, const Layout &layout, uint64_t index, uint64_t tag,
                                 const void *const *values, uint64_t count) {
        const auto &record = buffer_record_layout::of(&layout);
        if (record.members != count) buffer_failure(1);
        construct(owner, layout, index, tag, [&](byte *slot) {
            if (record.begin) record.begin(slot);
            size_t done = 0;
            try {
                for (; done < count; ++done) {
                    const auto &field = record.fields[done];
                    field.copy(slot + field.offset, static_cast<const byte *>(values[done]));
                }
            } catch (...) {
                record.unwind(slot, done);
                throw;
            }
        });
    }

    // A snapshot grants no access to the underlying values. All 64 result bits are data.
    inline uint64_t masks(const Header &owner, uint64_t start, uint64_t tag) {
        if (!owner.limit || start > owner.limit || tag >= empty) buffer_failure(1);
        uint64_t result = 0;
        for (unsigned lane = 0; lane < width; ++lane) {
            const auto code = owner.ctrl[start + lane];
            const auto bit = uint64_t{1} << lane;
            if (code == tag) result |= bit;
            if (code == empty) result |= bit << 16;
            if (code == deleted) result |= bit << 32;
            if (code < empty) result |= bit << 48;
        }
        return result;
    }

    // Each positive plan word names a live source plus one. Validate the entire
    // immutable plan before allocating the destination or touching any owner.
    inline void relocate(Header &owner, const Layout &layout, const buffer_header &plan) {
        if (plan.live < owner.live || plan.live < width - 1 || plan.live > plan.limit) buffer_failure(3);
        const auto *words = reinterpret_cast<const int64_t *>(plan.data);
        auto seen = std::make_unique<uint64_t[]>((size_t(owner.limit) + 63) / 64);
        uint32_t count = 0;
        for (uint32_t i = 0; i < plan.live; ++i) {
            if (!words[i]) continue;
            const auto source = uint64_t(words[i]) - 1;
            if (control(owner, source) >= empty) buffer_failure(1);
            const auto bit = uint64_t{1} << (source % 64);
            auto &block = seen[source / 64];
            if (block & bit) buffer_failure(1);
            block |= bit;
            ++count;
        }
        if (count != owner.live) buffer_failure(1);

        Header next;
        allocate(next, layout, plan.live);
        // No callback can throw from this point through publication and shell discard.
        for (uint32_t i = 0; i < plan.live; ++i) {
            if (!words[i]) continue;
            const auto source = uint64_t(words[i]) - 1;
            scpp_ir::buffer_relocate(layout, next.data + i * layout.width, owner.data + source * layout.width, 1);
            mark(next, i, owner.ctrl[source]);
            ++next.live;
        }
        owner.swap(next);
        reset(next, layout, false);
    }
}
#endif
