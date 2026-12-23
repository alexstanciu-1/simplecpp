#ifndef SCPP_INACTIVE_FIELD_HPP
#define SCPP_INACTIVE_FIELD_HPP
#include <new>

namespace scpp_ir {
// Private record storage. The payload is at offset zero for native borrows.
// A field can finish before its enclosing record or remain vacant on rollback.
template<class T>
struct inactive_field {
    union { T value; };
    bool live = false;

    inactive_field() noexcept {}
    inactive_field(const inactive_field& other) {
        if (other.live) copy_new(other.value);
    }
    inactive_field(inactive_field&& other) noexcept {
        if (other.live) move_new(other.value);
    }
    inactive_field& operator=(const inactive_field& other) {
        if (this != &other) {
            if (other.live) copy(other.value);
            else reset();
        }
        return *this;
    }
    inactive_field& operator=(inactive_field&& other) noexcept {
        if (this != &other) {
            if (other.live) move(other.value);
            else reset();
        }
        return *this;
    }
    ~inactive_field() noexcept { reset(); }

    void start() {
        ::new (static_cast<void*>(&value)) T();
        live = true;
    }
    void copy_new(const T& source) {
        ::new (static_cast<void*>(&value)) T(source);
        live = true;
    }
    void move_new(T& source) noexcept {
        ::new (static_cast<void*>(&value)) T(static_cast<T&&>(source));
        live = true;
    }
    void replace(T& source) noexcept { value = static_cast<T&&>(source); }
    void copy(const T& source) {
        if (!live) return copy_new(source);
        T staged(source);
        replace(staged);
    }
    void move(T& source) noexcept {
        if (live) replace(source);
        else move_new(source);
    }
    void finish() noexcept {
        live = false;
        value.~T();
    }
    void reset() noexcept { if (live) finish(); }
};
}
#endif
