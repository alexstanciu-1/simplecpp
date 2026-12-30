#pragma once
#include <new>

// Fixed private provider. The caller retains the alignment or the byte-array
// obligation until disposal. No descriptor or prefix is stored in the block.
namespace scpp::physical {
    using size_type = __SIZE_TYPE__;
    inline constexpr size_type ordinary = __STDCPP_DEFAULT_NEW_ALIGNMENT__;
    inline constexpr size_type maximum = __PTRDIFF_MAX__;

    inline constexpr bool valid_alignment(size_type n) noexcept {
        return n && !(n & (n - 1));
    }
    inline size_type checked_size(size_type bytes, size_type prefix = 0) {
        if (prefix > maximum || bytes > maximum - prefix) throw std::bad_alloc();
        return prefix + bytes;
    }
    inline void* acquire(size_type bytes, size_type alignment = ordinary) {
        if (!valid_alignment(alignment)) throw std::bad_alloc();
        checked_size(bytes);
        return alignment > ordinary ? ::operator new(bytes, std::align_val_t(alignment))
                                    : ::operator new(bytes);
    }
    inline void release(void* p, size_type alignment = ordinary) noexcept {
        if (alignment > ordinary) ::operator delete(p, std::align_val_t(alignment));
        else ::operator delete(p);
    }
    // Preserve the array allocation family, including constructor rollback.
    inline unsigned char* acquire_bytes(size_type bytes) {
        return new unsigned char[checked_size(bytes)];
    }
    inline void release_bytes(unsigned char* p) noexcept { delete[] p; }
}
