// The installed core needs only physical layouts and the bootstrap failure contract.
#if __has_include(<scpp/detail/buffer_boot.hpp>)
#include <scpp/detail/buffer_boot.hpp>
#else
// The checkout runtime supplies the same failure codes through packs.cpp.
// Keep its high-level exception construction out of this physical member.
#include <scpp/detail/vector_application_storage.hpp>
extern "C" [[noreturn]] void scpp_buffer_failure(int);
namespace scpp_ir {
    using sequence_layout = scpp::detail::element_layout;
    namespace sparse_support {
        [[noreturn]] inline void buffer_failure(int code) { scpp_buffer_failure(code); }
    }
    using sparse_support::buffer_failure;
}
#endif
#include "../../native/sparse_buffer.hpp"

namespace sparse {
    static Header &owner(const void *p) {
        return *static_cast<Header *>(const_cast<void *>(p));
    }

    static const Layout &layout(const void *p) {
        return *static_cast<const Layout *>(p);
    }

    extern "C" int64_t scpp_sparse_masks(const void *h, int64_t start, int64_t tag) {
        return std::bit_cast<int64_t>(masks(owner(h), start, tag));
    }

    extern "C" int64_t scpp_sparse_retire(const void *l, const void *h, int64_t release) {
        if (release) reset(owner(h), layout(l));
        else clear(owner(h), layout(l));
        return 1;
    }

    extern "C" int64_t scpp_sparse_erase(const void *l, const void *h, int64_t index) {
        erase(owner(h), layout(l), index);
        return 1;
    }

    extern "C" int64_t scpp_sparse_insert(const void *l, const void *h, int64_t index, int64_t tag,
                                           const void *const *fields, int64_t count) {
        construct_fields(owner(h), layout(l), index, tag, fields, count);
        return 1;
    }

    extern "C" int64_t scpp_sparse_insert_value(const void *l, const void *h, int64_t index, int64_t tag,
                                                 const void *value) {
        insert(owner(h), layout(l), index, tag, value);
        return 1;
    }

    extern "C" int64_t scpp_sparse_replace_value(const void *l, const void *h, int64_t index, const void *value) {
        scpp_ir::replace_live(layout(l), checked(owner(h), layout(l), index), value);
        return 1;
    }

    // The emitter checks the original slot immediately before replacing the projected value.
    extern "C" int64_t scpp_replace_live(const void *l, const void *slot, const void *value) {
        scpp_ir::replace_live(layout(l), static_cast<byte *>(const_cast<void *>(slot)), value);
        return 1;
    }

    extern "C" int64_t scpp_replace_member(const void *l, int64_t index, const void *slot, const void *value) {
        const auto &record = buffer_record_layout::of(&layout(l));
        if (uint64_t(index) >= record.members) buffer_failure(1);
        return scpp_replace_live(record.fields[index].child, slot, value);
    }

    extern "C" int64_t scpp_sparse_relocate(const void *l, const void *h, const void *plan) {
        relocate(owner(h), layout(l), *static_cast<const buffer_header *>(plan));
        return 1;
    }

    extern "C" void scpp_sparse_owner_drop(const void *l, void *h) noexcept {
        reset(owner(h), layout(l));
    }

    extern "C" void scpp_sparse_owner_assign(const void *l, void *h, const void *source) {
        assign(owner(h), layout(l), *static_cast<const Header *>(source));
    }

    extern "C" void scpp_sparse_owner_copy(const void *l, void *h, const void *source) {
        assign(*::new (h) Header{}, layout(l), *static_cast<const Header *>(source));
    }

    extern "C" void scpp_sparse_owner_replace(const void *l, void *h, void *source) noexcept {
        if (h == source) return;
        Header old;
        owner(h).swap(old);
        owner(h).swap(owner(source));
        reset(old, layout(l));
    }
}
