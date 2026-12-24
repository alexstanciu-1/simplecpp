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
    static_assert(sizeof(header) == 8);
    inline void* payload(header* c, size_type offset) noexcept {
        return reinterpret_cast<unsigned char*>(c) + offset;
    }
    inline header* allocate(const void* source, size_type bytes, size_type offset, construct init) {
        if (offset < sizeof(header) || offset > __STDCPP_DEFAULT_NEW_ALIGNMENT__
            || bytes > __PTRDIFF_MAX__ - offset) throw std::bad_alloc();
        auto* c = ::new (::operator new(bytes + offset)) header{};
        try {
            if (init) init(payload(c, offset), source);
            else __builtin_memcpy(payload(c, offset), source, bytes);
        } catch (...) {
            ::operator delete(c);
            throw;
        }
        return c;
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
    inline header* take(header*& slot) noexcept {
        auto* old = slot;
        slot = nullptr;
        return old;
    }
    inline void drop_weak(header* c) noexcept {
        if (c && !--c->weak_count) ::operator delete(c);
    }
    inline void drop_shared(header* c, size_type offset, destroy drop) noexcept {
        if (c && !--c->count) {
            if (drop) drop(payload(c, offset));
            drop_weak(c);
        }
    }
    template<class Release>
    inline void replace(header*& slot, header* next, Release release) noexcept {
        auto* old = slot;
        slot = next;
        release(old);
    }
    template<class Release> struct guard {
        header*& slot;
        Release release;
        ~guard() { release(slot); }
    };

    template<class Record> inline constexpr size_type offset = alignof(Record) > sizeof(header)
        ? alignof(Record) : sizeof(header);

    template<class Record>
    inline header* own(const Record& value) {
        static_assert(alignof(Record) <= __STDCPP_DEFAULT_NEW_ALIGNMENT__);
        if constexpr (__is_trivially_copyable(Record)) return allocate(&value, sizeof(Record), offset<Record>, nullptr);
        else return allocate(&value, sizeof(Record), offset<Record>, [](void* dst, const void* src) {
            ::new (dst) Record(*static_cast<const Record*>(src));
        });
    }
    template<class Record>
    inline header* fresh() {
        static_assert(alignof(Record) <= __STDCPP_DEFAULT_NEW_ALIGNMENT__);
        return allocate(nullptr, sizeof(Record), offset<Record>, [](void* dst, const void*) {
            ::new (dst) Record(model_storage::fields<Record>());
        });
    }
    template<class Record, destroy Before = nullptr, bool Ordered = false>
    inline void release(header* c) noexcept {
        drop_shared(c, offset<Record>, [](void* p) noexcept {
            if constexpr (Before != nullptr) Before(p);
            if constexpr (!Ordered) static_cast<Record*>(p)->~Record();
        });
    }
}
#endif
