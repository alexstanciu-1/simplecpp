#pragma once

template<class Owner>
concept has_native_payload = requires(const Owner& owner) { owner.operator->(); };

// Observe through the published control lifecycle without inspecting a payload layout.
template<class Owner>
class owner_watch {
    scpp::application_control* control = nullptr;
public:
    owner_watch() = default;
    explicit owner_watch(const Owner& owner) { reset(owner); }
    owner_watch(const owner_watch&) = delete;
    owner_watch& operator=(const owner_watch&) = delete;
    ~owner_watch() { if (control) control->release_weak(); }

    void reset(const Owner& owner) {
        auto* next = owner.slot;
        if (next) next->retain_weak();
        if (control) control->release_weak();
        control = next;
    }

    Owner lock() const {
        if (!control || !control->count) return {};
        control->retain_strong();
        return Owner{control};
    }
};
