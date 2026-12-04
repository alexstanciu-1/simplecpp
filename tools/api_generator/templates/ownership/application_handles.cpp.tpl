#pragma once
#include <scpp/owner_access.hpp>
namespace scpp {
// Control and view may refer to different subobjects of the same allocation.
template<class Record, bool Weak>
struct application_handle {
    application_control* ptr{};
    Record* view{};

    application_handle() noexcept = default;
    application_handle(application_control* control, Record* target) noexcept : ptr(control), view(target) { retain(); }
    application_handle(const application_handle& other) noexcept : application_handle(other.ptr, other.view) {}
    application_handle(application_handle&& other) noexcept : ptr(other.ptr), view(other.view) {
        other.ptr = nullptr;
        other.view = nullptr;
    }
    application_handle& operator=(application_handle other) noexcept {
        auto* old = ptr;
        auto* old_view = view;
        ptr = other.ptr;
        view = other.view;
        other.ptr = old;
        other.view = old_view;
        return *this;
    }
    ~application_handle() {
        if (ptr) {
            if constexpr (Weak) ptr->release_weak();
            else ptr->release_strong();
        }
    }
    void retain() noexcept {
        if (ptr) {
            if constexpr (Weak) ptr->retain_weak();
            else ptr->retain_strong();
        }
    }
};
template<class Owner, class Record>
struct application_weak : application_handle<Record, true> {
    application_weak() noexcept = default;
    explicit application_weak(const Owner& owner) noexcept : application_handle<Record, true>(owner.ptr, owner.view) {}
    bool is_empty() const noexcept { return this->ptr == nullptr; }
    Owner lock() const noexcept {
        Owner result;
        if (this->ptr && this->ptr->count) {
            this->ptr->retain_strong();
            result.ptr = this->ptr;
            result.view = this->view;
        }
        return result;
    }
};
}
