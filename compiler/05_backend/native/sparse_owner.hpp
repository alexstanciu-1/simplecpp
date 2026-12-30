#ifndef SCPP_PRIVATE_SPARSE_OWNER
#define SCPP_PRIVATE_SPARSE_OWNER
#include <bit>
#include <utility>

// Storage for independent slots. Neither the header nor its allocation owns a descriptor.
namespace sparse {
    using byte = unsigned char;
    using Layout = scpp_ir::sequence_layout;
    using scpp_ir::buffer_failure;
    constexpr byte empty = 128, deleted = 254, sentinel = 255;
    constexpr unsigned width = 16;

    struct Header {
        byte *data = nullptr;
        byte *ctrl = nullptr;
        uint32_t live = 0, limit = 0;

        Header() = default;
        Header(const Header &) = delete;
        Header &operator=(const Header &) = delete;

        void swap(Header &other) noexcept {
            std::swap(this->data, other.data);
            std::swap(this->ctrl, other.ctrl);
            std::swap(this->live, other.live);
            std::swap(this->limit, other.limit);
        }
    };
    static_assert(sizeof(Header) == 24 && alignof(Header) == 8);
    static_assert(offsetof(Header, data) == 0 && offsetof(Header, ctrl) == 8);
    static_assert(offsetof(Header, live) == 16 && offsetof(Header, limit) == 20);

    inline void init_controls(byte *ctrl, uint32_t limit) noexcept {
        std::memset(ctrl, empty, size_t(limit) + width);
        ctrl[limit] = sentinel;
    }

    inline void allocate(Header &owner, const Layout &layout, uint64_t limit) {
        if (owner.limit || limit < width - 1 || limit > UINT32_MAX || !layout.width
            || !std::has_single_bit(layout.alignment) || layout.width % layout.alignment
            || limit > PTRDIFF_MAX / layout.width) buffer_failure(3);
        auto *ctrl = scpp::physical::acquire_bytes(limit + width);
        try {
            owner.data = scpp_ir::buffer_allocate(layout, limit);
        } catch (...) {
            scpp::physical::release_bytes(ctrl);
            throw;
        }
        owner.ctrl = ctrl;
        owner.limit = static_cast<uint32_t>(limit);
        init_controls(ctrl, owner.limit);
    }

    inline void mark(Header &owner, uint32_t index, byte tag) noexcept {
        owner.ctrl[index] = tag;
        if (index < width - 1) owner.ctrl[size_t(owner.limit) + 1 + index] = tag;
    }

    inline byte control(const Header &owner, uint64_t index) {
        if (index >= owner.limit) buffer_failure(1);
        return owner.ctrl[index];
    }

    inline byte *checked(const Header &owner, const Layout &layout, uint64_t index) {
        if (control(owner, index) >= empty) buffer_failure(1);
        return owner.data + index * layout.width;
    }

    template<class Acquire>
    inline void construct(Header &owner, const Layout &layout, uint64_t index, uint64_t tag, Acquire acquire) {
        if (tag >= empty || control(owner, index) < empty) buffer_failure(1);
        acquire(owner.data + index * layout.width);
        mark(owner, static_cast<uint32_t>(index), static_cast<byte>(tag));
        ++owner.live;
    }

    inline void insert(Header &owner, const Layout &layout, uint64_t index, uint64_t tag, const void *value) {
        construct(owner, layout, index, tag, [&](byte *slot) {
            if (layout.copy) layout.copy(&layout, slot, static_cast<const byte *>(value), 1);
            else std::memcpy(slot, value, layout.width);
        });
    }

    // Withdraw occupancy before entering a descriptor's cleanup callback.
    inline void retire_at(Header &owner, const Layout &layout, uint32_t index, byte marker, bool retire) noexcept {
        mark(owner, index, marker);
        --owner.live;
        auto *slot = owner.data + index * layout.width;
        if (!retire) layout.discard(slot, 1);
        else if (layout.destroy) layout.destroy(&layout, slot, 1);
    }

    inline void clear(Header &owner, const Layout &layout, bool retire = true) noexcept {
        if (!owner.limit) return;
        if (layout.destroy || layout.release) {
            for (auto i = owner.limit; i && owner.live;) {
                if (owner.ctrl[--i] < empty) retire_at(owner, layout, i, empty, retire);
            }
        }
        owner.live = 0;
        init_controls(owner.ctrl, owner.limit);
    }

    inline void reset(Header &owner, const Layout &layout, bool retire = true) noexcept {
        Header old;
        owner.swap(old);
        clear(old, layout, retire);
        scpp_ir::buffer_free(layout, old.data);
        scpp::physical::release_bytes(old.ctrl);
    }

    inline void assign(Header &owner, const Layout &layout, const Header &source) {
        if (&owner == &source) return;
        Header next;
        if (source.limit) {
            allocate(next, layout, source.limit);
            try {
                for (uint32_t i = 0; i < source.limit; ++i) {
                    const auto tag = source.ctrl[i];
                    if (tag < empty) insert(next, layout, i, tag, source.data + i * layout.width);
                    else if (tag == deleted) mark(next, i, deleted);
                }
            } catch (...) {
                reset(next, layout, false);
                throw;
            }
        }
        owner.swap(next);
        reset(next, layout);
    }

    extern "C" void scpp_sparse_owner_assign(const void *, void *, const void *);
    extern "C" void scpp_sparse_owner_drop(const void *, void *) noexcept;
    extern "C" void scpp_sparse_owner_copy(const void *, void *, const void *);
    extern "C" void scpp_sparse_owner_replace(const void *, void *, void *) noexcept;

    // Bind static evidence for typed C++ scopes. LLVM passes the same evidence explicitly.
    template<class T, const Layout &Provider = scpp::detail::vector_element_layout<T>>
    struct Bound final : Header {
        static constexpr const Layout &layout = []() -> const Layout & {
            if constexpr (requires { T::scpp_range; }) return T::scpp_range.range;
            else return Provider;
        }();

        Bound() noexcept = default;
        Bound(const Bound &source) { scpp_sparse_owner_assign(&Bound::layout, this, &source); }
        Bound &operator=(const Bound &source) {
            scpp_sparse_owner_assign(&Bound::layout, this, &source);
            return *this;
        }
        Bound(Bound &&source) noexcept { this->swap(source); }
        Bound &operator=(Bound &&source) noexcept {
            scpp_sparse_owner_replace(&Bound::layout, this, &source);
            return *this;
        }
        ~Bound() { scpp_sparse_owner_drop(&Bound::layout, this); }
    };
    static_assert(sizeof(Bound<uint8_t>) == sizeof(Header));
}
#endif
