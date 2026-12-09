#ifndef SCPP_IR_MODEL_FIELDS_HPP
#define SCPP_IR_MODEL_FIELDS_HPP
namespace scpp_ir {
// The native selector borrows the same payload word used by lowered reads and writes.
struct model_nullable_int64 {
    scpp::int64 f_present{};
    scpp::int64 f_payload{};
    model_nullable_int64& operator=(const scpp::nullable_int64& input) {
        f_present = input.has_value();
        f_payload = f_present ? input.checked_ref() : 0;
        return *this;
    }
    bool has_value() const noexcept { return f_present != 0; }
    const scpp::int64& checked_ref() const {
        if (!has_value()) scpp::nullable_int64{}.value();
        return f_payload;
    }
};

template<class T> struct model_owner {
    control* slot{};
    model_owner() = default;
    explicit model_owner(control* owned) noexcept : slot(owned) {}
    model_owner(const model_owner& other) noexcept : slot(retain_shared(other.slot)) {}
    model_owner(model_owner&& other) noexcept : slot(take(other.slot)) {}
    model_owner& operator=(const model_owner& other) noexcept {
        replace(slot, retain_shared(other.slot), drop_shared);
        return *this;
    }
    ~model_owner() { drop_shared(slot); }
    explicit operator bool() const noexcept { return slot != nullptr; }
    const void* identity() const noexcept { return slot; }
    scpp::int64 use_count() const noexcept { return slot ? slot->count : 0; }
    T* operator->() const requires requires { sizeof(T); } { return static_cast<T*>(require(slot)); }
};

template<class T> struct model_owner_vector {
    sequence storage{shared_elements};
    scpp::int64 size() const noexcept { return storage.size(); }
    void append(const model_owner<T>& owner) { storage.append_copy(&owner.slot); }
    void clear() { storage.clear(); }
    model_owner<T> at(scpp::int64 index) const {
        return model_owner<T>{retain_shared(sequence_slot<control*>(storage, index))};
    }
};
}
#endif
