#pragma once
namespace scpp {
[[noreturn]] void throw_empty_owner();
[[noreturn]] void throw_invalid_object_cast();
inline void retain_owner_count(__UINT32_TYPE__& count) noexcept {
    if (count == __UINT32_MAX__) __builtin_trap();
    ++count;
}
// Thread-confined control shared by every typed view of one application allocation.
// Each concrete allocation supplies one static table for its two lifetime boundaries.
struct application_control {
    __UINT32_TYPE__ count{1};
    __UINT32_TYPE__ weak_count{1};
    struct lifecycle {
        void (*destroy)(application_control*) noexcept;
        void (*dispose)(application_control*) noexcept;
    };
    const lifecycle* ops;
    explicit application_control(const lifecycle& table) noexcept : ops(&table) {}
    void retain_strong() noexcept { retain_owner_count(count); }
    void retain_weak() noexcept { retain_owner_count(weak_count); }
    void release_strong() noexcept { if (--count == 0) release_value(); }
    void release_weak() noexcept { if (--weak_count == 0) ops->dispose(this); }
private:
    void release_value() noexcept { ops->destroy(this); release_weak(); }
};
}
