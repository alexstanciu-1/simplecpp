#pragma once
#include "scpp/detail/vector_application_storage.hpp"
#ifndef SCPP_APPLICATION_ITERATION_OUTPUT
#define SCPP_APPLICATION_ITERATION_OUTPUT
namespace scpp::detail {
template<class Slot> struct iteration_output {
    using value_type = Slot;
    // Compiler-owned copied value; empty construction never invokes the element constructor.
    union { value_type value; unsigned char empty[sizeof(value_type)]; };
    bool active = false;
    iteration_output() noexcept : empty{} {}
    iteration_output(const iteration_output&) = delete;
    iteration_output& operator=(const iteration_output&) = delete;
    iteration_output(iteration_output&& other) noexcept : empty{} {
        if (other.active) { ::new (::scpp::detail::collection_slot{&value}) value_type(static_cast<value_type&&>(other.value)); active = true; other.finish_transfer(); }
    }
    ~iteration_output() { if (active) value.~value_type(); }
    void finish_transfer() noexcept {
        []<class T>(T& moved) noexcept {
            if constexpr (requires { moved.scpp_escape_end_transport(); }) moved.scpp_escape_end_transport();
            else moved.~T();
        }(value);
        active = false;
    }
    void publish(const value_type& selected) {
        if (!active) {
            ::new (::scpp::detail::collection_slot{&value}) value_type(selected);
            active = true;
            return;
        }
        []<class T>(T& current, const T& source) {
            if constexpr (__is_nothrow_constructible(T, const T&) && __is_nothrow_assignable(T&, const T&)) {
                current = source;
            } else {
                iteration_output replacement;
                ::new (::scpp::detail::collection_slot{&replacement.value}) T(source);
                replacement.active = true;
                current = static_cast<T&&>(replacement.value);
                replacement.finish_transfer();
            }
        }(value, selected);
    }
};
}
#endif
#ifndef SCPP_APPLICATION_VECTOR_BASE
#define SCPP_APPLICATION_VECTOR_BASE
namespace scpp::detail {
template<class Slot, class Count, class bool_t>
class application_vector {
protected:
    vector_storage storage_{vector_element_layout<Slot>};
    using iteration_output = ::scpp::detail::iteration_output<Slot>;
    Count capacity() const noexcept;
    void resize(Count count, const Slot& fill);
    void compact();
    void compact(Count capacity);
    void reserve(Count count);
    Count iteration_limit() const;
    bool_t iteration_next(Count& position, Count limit, Slot& value) const;
    bool_t iteration_next(Count& position, Count limit, Count& key, Slot& value) const;
    bool_t iteration_next(Count& position, Count limit, iteration_output& output) const;
    bool_t iteration_next(Count& position, Count limit, Count& key, iteration_output& output) const;

public:
    const Slot& scpp_escape_read_slot(Count index) const & {
        return *reinterpret_cast<const Slot*>(storage_.slot(static_cast<unsigned long long>(index), sizeof(Slot)));
    }
    const Slot& scpp_escape_read_slot(Count) const && = delete;
    application_vector() noexcept = default;
    application_vector(const application_vector&) = default;
    application_vector(application_vector&&) noexcept = default;
    application_vector& operator=(const application_vector&) = default;
    application_vector& operator=(application_vector&&) noexcept = default;
    Count size() const;
    bool_t empty() const noexcept;
    void clear() noexcept;
    bool_t remove(Count index);
    bool_t has(Count index) const noexcept;
    void append(Slot value);
    Slot at(Count index) const;
    void set(Count index, Slot value);
    // Compiler traversal API: caller keeps this wrapper alive; no element references escape.
    Slot& iteration_reference(Count index);
    Slot& checked_slot(Count index) & { return iteration_reference(index); }

};
template<class Slot, class Count, class bool_t> inline Count application_vector<Slot, Count, bool_t>::size() const { return static_cast<Count>(storage_.size()); }
template<class Slot, class Count, class bool_t> inline bool_t application_vector<Slot, Count, bool_t>::empty() const noexcept { return storage_.size() == 0; }
template<class Slot, class Count, class bool_t> inline void application_vector<Slot, Count, bool_t>::clear() noexcept { storage_.clear(); }
template<class Slot, class Count, class bool_t> inline void application_vector<Slot, Count, bool_t>::append(Slot value) {
    ::new (::scpp::detail::collection_slot{storage_.fresh_slot(sizeof(Slot))}) Slot(static_cast<Slot&&>(value));
    storage_.finish_append();
}
template<class Slot, class Count, class bool_t> inline Slot application_vector<Slot, Count, bool_t>::at(Count index) const {
    return *reinterpret_cast<const Slot*>(storage_.slot(static_cast<unsigned long long>(index), sizeof(Slot)));
}
template<class Slot, class Count, class bool_t> inline Slot& application_vector<Slot, Count, bool_t>::iteration_reference(Count index) {
    return *reinterpret_cast<Slot*>(storage_.slot(static_cast<unsigned long long>(index), sizeof(Slot)));
}
template<class Slot, class Count, class bool_t> inline void application_vector<Slot, Count, bool_t>::set(Count index, Slot value) { iteration_reference(index) = static_cast<Slot&&>(value); }
template<class Slot, class Count, class bool_t> inline bool_t application_vector<Slot, Count, bool_t>::remove(Count index) { return index >= 0 && storage_.remove(static_cast<unsigned long long>(index)); }
template<class Slot, class Count, class bool_t> inline bool_t application_vector<Slot, Count, bool_t>::has(Count index) const noexcept {
    return index >= 0 && static_cast<unsigned long long>(index) < storage_.size();
}
template<class Slot, class Count, class bool_t> inline Count application_vector<Slot, Count, bool_t>::capacity() const noexcept { return static_cast<Count>(storage_.capacity()); }
template<class Slot, class Count, class bool_t> inline void application_vector<Slot, Count, bool_t>::resize(Count count, const Slot& fill) {
    if (count < 0) ::scpp::detail::collection_value_error("negative_vector_size");
    if (static_cast<unsigned long long>(count) > ::scpp::detail::vector_capacity_limit(sizeof(Slot)))
        ::scpp::detail::collection_length("vector_capacity_out_of_range");
    storage_.resize(static_cast<unsigned long long>(count), &fill);
}
template<class Slot, class Count, class bool_t> inline void application_vector<Slot, Count, bool_t>::compact() { storage_.compact(storage_.size()); }
template<class Slot, class Count, class bool_t> inline void application_vector<Slot, Count, bool_t>::compact(Count count) {
    if (count < 0) ::scpp::detail::collection_value_error("negative_vector_capacity");
    if (static_cast<unsigned long long>(count) > ::scpp::detail::vector_capacity_limit(sizeof(Slot)))
        ::scpp::detail::collection_length("vector_capacity_out_of_range");
    storage_.compact(static_cast<unsigned long long>(count));
}
template<class Slot, class Count, class bool_t> inline void application_vector<Slot, Count, bool_t>::reserve(Count count) {
    if (count < 0) ::scpp::detail::collection_value_error("negative_vector_capacity");
    if (static_cast<unsigned long long>(count) > ::scpp::detail::vector_capacity_limit(sizeof(Slot)))
        ::scpp::detail::collection_length("vector_capacity_out_of_range");
    storage_.reserve(static_cast<unsigned long long>(count));
}
template<class Slot, class Count, class bool_t> inline Count application_vector<Slot, Count, bool_t>::iteration_limit() const { return size(); }
template<class Slot, class Count, class bool_t> inline bool_t application_vector<Slot, Count, bool_t>::iteration_next(Count& position, Count limit, Slot& value) const {
    Count key;
    return iteration_next(position, limit, key, value);
}
template<class Slot, class Count, class bool_t> inline bool_t application_vector<Slot, Count, bool_t>::iteration_next(Count& position, Count limit, Count& key, Slot& value) const {
    if (position < 0 || limit < 0) ::scpp::detail::collection_bounds("iteration_bounds");
    const auto* item = position < limit && has(position) ? &scpp_escape_read_slot(position) : nullptr;
    if (!item) return false;
    auto selected = *item;
    const auto selected_key = position;
    ++position;
    key = selected_key;
    value = static_cast<Slot&&>(selected);
    return true;
}
template<class Slot, class Count, class bool_t> inline bool_t application_vector<Slot, Count, bool_t>::iteration_next(Count& position, Count limit, iteration_output& output) const {
    Count key;
    return iteration_next(position, limit, key, output);
}
template<class Slot, class Count, class bool_t> inline bool_t application_vector<Slot, Count, bool_t>::iteration_next(Count& position, Count limit, Count& key, iteration_output& output) const {
    if (position < 0 || limit < 0) ::scpp::detail::collection_bounds("iteration_bounds");
    const auto* item = position < limit && has(position) ? &scpp_escape_read_slot(position) : nullptr;
    if (!item) return false;
    output.publish(*item);
    key = position++;
    return true;
}

}
#endif
