#ifndef SCPP_IR_OWNER_SUPPORT_HPP
#define SCPP_IR_OWNER_SUPPORT_HPP
#include <scpp/owner_access.hpp>
#include <new>

namespace scpp_ir {
using control = scpp::application_control;

using erased_method = void (*)();
struct method_entry { const char* id; erased_method method; };

// Allocation owns the backing bytes. Its payload hooks own field lifetimes.
struct allocation final : control {
    using destructor = void (*)() noexcept;
    destructor destroy;
    using payload_destructor = void (*)(void*) noexcept;
    payload_destructor destroy_fields{};
    unsigned char* payload{};
    const char* const* types{};
    const method_entry* methods{};
    explicit allocation(destructor fn) : control(table), destroy(fn) {}
    allocation(const void* value, __SIZE_TYPE__ bytes, payload_destructor drop = nullptr) : control(table), destroy(nullptr), destroy_fields(drop), payload(new unsigned char[bytes]) {
        __builtin_memcpy(payload, value, bytes);
    }
    using payload_constructor = void (*)(void*, const void*);
    allocation(const void* value, __SIZE_TYPE__ bytes, payload_constructor construct, payload_destructor drop)
        : control(table), destroy(nullptr), destroy_fields(drop), payload(new unsigned char[bytes]) {
        try {
            construct(payload, value);
        } catch (...) {
            delete[] payload;
            throw;
        }
    }
    static void destroy_payload(control* c) noexcept {
        auto* a = static_cast<allocation*>(c);
        if (a->destroy_fields) a->destroy_fields(a->payload);
        if (a->destroy) a->destroy();
        delete[] a->payload;
    }
    static void dispose(control* c) noexcept { delete static_cast<allocation*>(c); }
    static inline constexpr lifecycle table{destroy_payload, dispose};
};

// Begin the concrete record lifetime in its final storage. C++ unwinds any
// successfully copied members if a later member copy throws.
template<class Record, allocation::payload_destructor BeforeDrop = nullptr>
inline control* own_record(const Record& source) {
    static_assert(alignof(Record) <= __STDCPP_DEFAULT_NEW_ALIGNMENT__);
    if constexpr (__is_trivially_copyable(Record)) return new allocation(&source, sizeof(Record), BeforeDrop);
    return new allocation(&source, sizeof(Record),
        [](void* dst, const void* src) { ::new (dst) Record(*static_cast<const Record*>(src)); },
        [](void* ptr) noexcept {
            if constexpr (BeforeDrop != nullptr) BeforeDrop(ptr);
            static_cast<Record*>(ptr)->~Record();
        });
}

// Exported payloads with authored constructors grant this helper access to field initialization.
struct model_storage_tag {};
struct model_storage {
    template<class Record> static Record fields() {
        if constexpr (requires { Record(model_storage_tag{}); }) return Record(model_storage_tag{});
        else return Record{};
    }
};

template<class Record, void (*DropFields)(void*, bool) noexcept, bool DropsNativeFields = false>
inline control* default_record() {
    static_assert(alignof(Record) <= __STDCPP_DEFAULT_NEW_ALIGNMENT__);
    return new allocation(nullptr, sizeof(Record),
        [](void* dst, const void*) { ::new (dst) Record(model_storage::fields<Record>()); },
        [](void* ptr) noexcept {
            DropFields(ptr, DropsNativeFields);
            if constexpr (!DropsNativeFields) static_cast<Record*>(ptr)->~Record();
        });
}

template<class Field>
inline void destroy_field(Field& field) noexcept { field.~Field(); }

inline control* identify(control* c, const char* const* types, const method_entry* methods) noexcept {
    static_cast<allocation*>(c)->methods = methods;
    static_cast<allocation*>(c)->types = types;
    return c;
}
inline const erased_method* lookup(control* c, const char* id) {
    for (auto p = static_cast<allocation*>(c)->methods; p && p->id; ++p) if (p->id == id) return &p->method;
    scpp::throw_invalid_object_cast();
}
inline bool is_type(control* c, const char* id) noexcept {
    if (c) for (auto p = static_cast<allocation*>(c)->types; p && *p; ++p) if (*p == id) return true;
    return false;
}
// A cast with a statically compatible target checks only the owner's presence.
inline void check_type(control* c, const char* id) {
    if (!c || (id && !is_type(c, id))) scpp::throw_invalid_object_cast();
}

inline void* require(control* c) {
    if (!c) scpp::throw_empty_owner();
    return static_cast<allocation*>(c)->payload;
}

// A native caller may supply a control from another backend.
inline const void* borrow_model(control* c, const char* id) {
    if (!c || !c->count) scpp::throw_empty_owner();
    if (c->ops != &allocation::table) scpp::throw_invalid_object_cast();
    check_type(c, id);
    return require(c);
}

// Only the unpublished factory owns this payload. Its normal cleanup runs immediately
// after this inner guard on unwinding, dropping the payload with a zero strong count.
inline void begin_construction(control* c) noexcept { c->count = 0; }
inline void end_construction(control* c) noexcept { c->count = 1; }

inline control* retain_shared(control* c) noexcept {
    if (c) c->retain_strong();
    return c;
}
inline control* retain_weak(control* c) noexcept {
    if (c) c->retain_weak();
    return c;
}
inline control* lock(control* c) noexcept {
    return c && c->count ? retain_shared(c) : nullptr;
}
inline control* take(control*& slot) noexcept {
    auto* value = slot;
    slot = nullptr;
    return value;
}
inline void drop_unique(control* c) noexcept {
    if (c) {
        allocation::destroy_payload(c);
        allocation::dispose(c);
    }
}
inline void drop_shared(control* c) noexcept {
    if (c) c->release_strong();
}
inline void drop_weak(control* c) noexcept {
    if (c) c->release_weak();
}
inline void replace(control*& slot, control* acquired, void (*release)(control*) noexcept) noexcept {
    auto* previous = slot;
    slot = acquired;
    release(previous);
}
// Hold the acquired reference until the awaiting caller accepts it or the frame is destroyed.
template<void (*Drop)(control*) noexcept> class task_owner_value {
    control* owned;
public:
    explicit task_owner_value(control* acquired) noexcept : owned(acquired) {}
    task_owner_value(task_owner_value&& other) noexcept : owned(take(other.owned)) {}
    ~task_owner_value() { Drop(owned); }
    control* release() noexcept { return take(owned); }
};

using task_shared_value = task_owner_value<drop_shared>;
using task_weak_value = task_owner_value<drop_weak>;

struct scope_drop {
    control*& slot;
    void (*release)(control*) noexcept;
    ~scope_drop() { release(slot); }
};
}
#endif
