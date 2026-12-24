#ifndef SCPP_EXACT_OWNER_HPP
#define SCPP_EXACT_OWNER_HPP
#include <scpp/owner_access.hpp>
#include <new>

// Closed ownership never crosses an erased boundary. The caller supplies
// layout evidence on operations that touch the payload, including final drop.
namespace scpp_ir::exact {
    using size_type = __SIZE_TYPE__;
    using destroy = void (*)(void*) noexcept;
    using construct = void (*)(void*, const void*);
    struct alignas(8) header {
        __UINT32_TYPE__ count{1};
        __UINT32_TYPE__ weak_count{1};
    };
    static_assert(sizeof(header) == 8 && __builtin_offsetof(header, count) == 0
                  && __builtin_offsetof(header, weak_count) == 4);
    inline void* payload(header* c, size_type offset) noexcept {
        return reinterpret_cast<unsigned char*>(c) + offset;
    }
    // A void prefix denotes direct payload storage. Its alignment comes
    // from the same layout at acquisition and disposal.
    template<class Prefix>
    inline Prefix* allocate_storage(const void* source, size_type bytes, size_type offset, construct init, size_type align) {
        if constexpr (__is_same(Prefix, header))
            if (offset != sizeof(header) && offset != scpp::physical::ordinary) throw std::bad_alloc();
        pending_block<Prefix> block(bytes, offset, align);
        if (init) init(block.storage(), source);
        else __builtin_memcpy(block.storage(), source, bytes);
        return block.publish();
    }
    inline header* allocate(const void* source, size_type bytes, size_type offset, construct init) {
        return allocate_storage<header>(source, bytes, offset, init, scpp::physical::ordinary);
    }
    inline void* require(header* c, size_type offset) {
        if (!c) scpp::throw_empty_owner();
        return payload(c, offset);
    }
    inline header* retain_shared(header* c) noexcept {
        if (c) scpp::retain_owner_count(c->count);
        return c;
    }
    inline header* retain_weak(header* c) noexcept {
        if (c) scpp::retain_owner_count(c->weak_count);
        return c;
    }
    inline header* lock(header* c) noexcept { return c && c->count ? retain_shared(c) : nullptr; }
    inline void* require(void* p) {
        if (!p) scpp::throw_empty_owner();
        return p;
    }
    template<class Prefix>
    inline Prefix* take(Prefix*& slot) noexcept {
        auto* old = slot;
        slot = nullptr;
        return old;
    }
    inline void drop_weak(header* c) noexcept {
        if (c && !--c->weak_count) pending_block<header>::dispose(c);
    }
    inline void drop_shared(header* c, size_type offset, destroy drop) noexcept {
        if (c && !--c->count) {
            if (drop) drop(payload(c, offset));
            drop_weak(c);
        }
    }
    inline void drop_unique(void* p, size_type align, destroy drop) noexcept {
        if (!p) return;
        if (drop) drop(p);
        pending_block<void>::dispose(p, align);
    }
    template<class Prefix, class Next, class Release>
    inline void replace(Prefix*& slot, Next next, Release release) noexcept {
        auto* old = slot;
        slot = next;
        release(old);
    }
    template<class Prefix, class Release> struct guard {
        Prefix*& slot;
        Release release;
        ~guard() {
            if constexpr (__is_same(Prefix, void)) release(take(slot));
            else release(slot);
        }
    };

    template<class Record> inline constexpr size_type offset = alignof(Record) > sizeof(header)
        ? alignof(Record) : sizeof(header);

    template<class Record, class Prefix>
    inline Prefix* create(const Record* value, construct init) {
        if constexpr (__is_same(Prefix, void))
            return allocate_storage<void>(value, sizeof(Record), 0, init, alignof(Record));
        else {
            static_assert(alignof(Record) <= scpp::physical::ordinary);
            return allocate(value, sizeof(Record), offset<Record>, init);
        }
    }
    template<class Record, class Prefix = header>
    inline Prefix* own(const Record& value) {
        if constexpr (__is_trivially_copyable(Record)) return create<Record, Prefix>(&value, nullptr);
        else return create<Record, Prefix>(&value, [](void* dst, const void* src) {
            ::new (dst) Record(*static_cast<const Record*>(src));
        });
    }
    template<class Record, class Prefix = header>
    inline Prefix* fresh() {
        return create<Record, Prefix>(nullptr, [](void* dst, const void*) {
            ::new (dst) Record(model_storage::fields<Record>());
        });
    }
    template<class Record, destroy Before = nullptr, bool Ordered = false, class Prefix = header>
    inline void release(Prefix* c) noexcept {
        auto finish = [](void* p) noexcept {
            if constexpr (Before != nullptr) Before(p);
            if constexpr (!Ordered) static_cast<Record*>(p)->~Record();
        };
        if constexpr (__is_same(Prefix, void)) drop_unique(c, alignof(Record), finish);
        else drop_shared(c, offset<Record>, finish);
    }
}
#endif
