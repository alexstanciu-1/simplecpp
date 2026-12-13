#ifndef SCPP_IR_STORED_OPTIONAL_HPP
#define SCPP_IR_STORED_OPTIONAL_HPP

namespace scpp_ir {
// The raw layout is also used by lexical optionals. Only the container wrapper
// owns the presence-guarded authored cleanup.
template<class Optional, void (*Drop)(const void*) noexcept = nullptr>
struct stored_optional {
    Optional value{};
    bool armed = true;
    using payload = decltype(Optional::f_payload);
    static_assert(__is_constructible(payload, const payload&));
    static_assert(__is_nothrow_assignable(payload&, payload&&));
    static_assert(__is_nothrow_destructible(payload));

    explicit stored_optional(const Optional& source) { copy_present(value, source); }
    stored_optional(const stored_optional& source) : stored_optional(source.value) {}
    stored_optional(stored_optional&& source) noexcept { source.move_into(value); }
    stored_optional& operator=(stored_optional&& source) noexcept {
        if (this != &source) source.move_into(value);
        return *this;
    }
    ~stored_optional() {
        if (armed) retire(value);
    }

    bool has_value() const noexcept { return value.f_present != 0; }

    void copy_into(Optional& destination) const {
        stored_optional staged(*this);
        staged.move_into(destination);
    }

    Optional iteration_snapshot() const {
        Optional snapshot{};
        copy_present(snapshot, value);
        return snapshot;
    }

    // A present advance assigns the live output. An absent advance ends its payload lifetime.
    static void publish_iteration(Optional& destination, Optional& snapshot) noexcept {
        if (!snapshot.f_present) retire(destination);
        destination.f_payload = static_cast<payload&&>(snapshot.f_payload);
        destination.f_present = snapshot.f_present;
    }

    static stored_optional take(Optional& source) noexcept {
        return stored_optional(source, transfer{});
    }

    static stored_optional stage_hash_entry(Optional& source) noexcept {
        return stored_optional(source, transfer{}, false);
    }

private:
    struct transfer {};

    static void copy_present(Optional& destination, const Optional& source) {
        if (source.f_present) {
            destination.f_payload = source.f_payload;
            destination.f_present = 1;
        }
    }

    stored_optional(Optional& source, transfer, bool live = true) noexcept : armed(live) {
        if (source.f_present) {
            value.f_payload = static_cast<payload&&>(source.f_payload);
            value.f_present = 1;
            source.f_present = 0;
        }
    }

    static void retire(Optional& destination) noexcept {
        if constexpr (Drop != nullptr)
            if (destination.f_present) Drop(&destination.f_payload);
        destination.f_present = 0;
    }

    void move_into(Optional& destination) noexcept {
        retire(destination);
        if (value.f_present) {
            destination.f_payload = static_cast<payload&&>(value.f_payload);
            destination.f_present = 1;
            value.f_present = 0;
        } else destination.f_payload = payload{};
    }
};

template<class Optional, void (*Drop)(const void*) noexcept>
void publish_hash_value(Optional* out, const stored_optional<Optional, Drop>& value) {
    value.copy_into(*out);
}
}

#endif
