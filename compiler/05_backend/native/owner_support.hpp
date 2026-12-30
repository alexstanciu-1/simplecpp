#ifndef SCPP_IR_OWNER_SUPPORT_HPP
#define SCPP_IR_OWNER_SUPPORT_HPP
#include <scpp/owner_access.hpp>
#include <scpp/detail/physical_storage.hpp>

namespace scpp_ir {
using control = scpp::application_control;

using erased_method = void (*)();
struct method_entry { const char* id; erased_method method; };

// Only prepared layouts enter this interface. The temporary owns the raw
// block until initialization succeeds. Published aliases never copy the guard.
template<class Header>
class pending_block {
    using size_type = scpp::physical::size_type;
    Header* address;
    size_type alignment;
    size_type offset;
public:
    pending_block(const pending_block&) = delete;
    pending_block& operator=(const pending_block&) = delete;

    template<class... Args>
    pending_block(size_type bytes, size_type prefix, size_type align, Args&&... args)
        : alignment(align), offset(prefix) {
        if constexpr (__is_same(Header, void)) {
            static_assert(sizeof...(Args) == 0);
            if (prefix) throw std::bad_alloc();
            address = scpp::physical::acquire(bytes, align);
        } else {
            static_assert(__is_nothrow_constructible(Header, Args...));
            if (prefix < sizeof(Header) || align < alignof(Header)) throw std::bad_alloc();
            auto* raw = scpp::physical::acquire(scpp::physical::checked_size(bytes, prefix), align);
            address = ::new (raw) Header(static_cast<Args&&>(args)...);
        }
    }
    auto& header() const noexcept { return *address; }
    void* storage() const noexcept { return reinterpret_cast<unsigned char*>(address) + offset; }
    Header* publish() noexcept {
        auto* result = address;
        address = nullptr;
        return result;
    }
    static void dispose(Header* block, size_type align = scpp::physical::ordinary) noexcept {
        if constexpr (!__is_same(Header, void)) block->~Header();
        scpp::physical::release(block, align);
    }
    ~pending_block() { if (address) dispose(address, alignment); }
};

// Allocation owns the backing bytes. Its payload hooks own field lifetimes.
struct allocation final : control {
    static void* operator new(__SIZE_TYPE__ bytes) { return scpp::physical::acquire(bytes); }
    static void operator delete(void* p) noexcept { scpp::physical::release(p); }
    using destructor = void (*)() noexcept;
    destructor destroy;
    using payload_destructor = void (*)(void*) noexcept;
    payload_destructor destroy_fields{};
    unsigned char* payload{};
    const char* const* types{};
    const method_entry* methods{};
    explicit allocation(destructor fn) : control(table), destroy(fn) {}
    allocation(const void* value, __SIZE_TYPE__ bytes, payload_destructor drop = nullptr) : control(table), destroy(nullptr), destroy_fields(drop), payload(scpp::physical::acquire_bytes(bytes)) {
        __builtin_memcpy(payload, value, bytes);
    }
    using payload_constructor = void (*)(void*, const void*);
    allocation(const void* value, __SIZE_TYPE__ bytes, payload_constructor construct, payload_destructor drop)
        : control(table), destroy(nullptr), destroy_fields(drop), payload(scpp::physical::acquire_bytes(bytes)) {
        try {
            construct(payload, value);
        } catch (...) {
            scpp::physical::release_bytes(payload);
            throw;
        }
    }
    static void destroy_payload(control* c) noexcept {
        auto* a = static_cast<allocation*>(c);
        if (a->destroy_fields) a->destroy_fields(a->payload);
        if (a->destroy) a->destroy();
        scpp::physical::release_bytes(a->payload);
    }
    static void dispose(control* c) noexcept { delete static_cast<allocation*>(c); }
    static inline constexpr lifecycle table{destroy_payload, dispose};
};

// A dynamic application record has a control followed by its aligned payload.
// The ordinary control prefix keeps erased strong/weak operations unchanged.
// Only these callbacks identify the extended descriptor in a foreign control.
struct dynamic_descriptor {
    control::lifecycle life;
    allocation::payload_destructor drop;
    const char* const* types;
    const method_entry* methods;
};
static_assert(__is_standard_layout(dynamic_descriptor));
static_assert(sizeof(dynamic_descriptor) == 5 * sizeof(void*));
static_assert(sizeof(control) % __STDCPP_DEFAULT_NEW_ALIGNMENT__ == 0);

inline void* dynamic_payload(control* c) noexcept { return c + 1; }
inline const dynamic_descriptor& descriptor(control* c) noexcept {
    return *reinterpret_cast<const dynamic_descriptor*>(c->ops);
}
extern "C" inline void scpp_owner_dynamic_destroy(control* c) noexcept {
    if (auto drop = descriptor(c).drop) drop(dynamic_payload(c));
}
extern "C" inline void scpp_owner_dynamic_dispose(control* c) noexcept {
    pending_block<control>::dispose(c);
}
inline bool dynamic_record(control* c) noexcept {
    return c->ops->dispose == scpp_owner_dynamic_dispose && c->ops->destroy == scpp_owner_dynamic_destroy;
}

template<const char* const* Types, const method_entry* Methods, allocation::payload_destructor Drop>
inline constexpr dynamic_descriptor record_ops{{scpp_owner_dynamic_destroy, scpp_owner_dynamic_dispose}, Drop, Types, Methods};

inline control* make_dynamic(const dynamic_descriptor& ops, const void* value, __SIZE_TYPE__ bytes,
                             allocation::payload_constructor construct) {
    pending_block<control> block(bytes, sizeof(control), scpp::physical::ordinary, ops.life);
    if (construct) construct(block.storage(), value);
    else __builtin_memcpy(block.storage(), value, bytes);
    return block.publish();
}

template<const char* const* Types, const method_entry* Methods, allocation::payload_destructor Drop>
inline control* make_record(const void* value, __SIZE_TYPE__ bytes, allocation::payload_constructor construct) {
    if constexpr (Types != nullptr) return make_dynamic(record_ops<Types, Methods, Drop>, value, bytes, construct);
    if (construct) return new allocation(value, bytes, construct, Drop);
    return new allocation(value, bytes, Drop);
}

// Begin the concrete record lifetime in its final storage. C++ unwinds any
// successfully copied members if a later member copy throws.
template<class Record, allocation::payload_destructor BeforeDrop = nullptr,
         const char* const* Types = nullptr, const method_entry* Methods = nullptr>
inline control* own_record(const Record& source) {
    static_assert(alignof(Record) <= __STDCPP_DEFAULT_NEW_ALIGNMENT__);
    if constexpr (__is_trivially_copyable(Record)) {
        return make_record<Types, Methods, BeforeDrop>(&source, sizeof(Record), nullptr);
    } else {
        constexpr auto drop = +[](void* ptr) noexcept {
            if constexpr (BeforeDrop != nullptr) BeforeDrop(ptr);
            static_cast<Record*>(ptr)->~Record();
        };
        return make_record<Types, Methods, drop>(&source, sizeof(Record),
            [](void* dst, const void* src) { ::new (dst) Record(*static_cast<const Record*>(src)); });
    }
}

// Exported payloads with authored constructors grant this helper access to field initialization.
struct model_storage_tag {};
struct model_storage {
    template<class Record> static Record fields() {
        if constexpr (requires { Record(model_storage_tag{}); }) return Record(model_storage_tag{});
        else return Record{};
    }
};

template<class Record, void (*DropFields)(void*, bool) noexcept, bool DropsNativeFields = false,
         const char* const* Types = nullptr, const method_entry* Methods = nullptr>
inline control* default_record() {
    static_assert(alignof(Record) <= __STDCPP_DEFAULT_NEW_ALIGNMENT__);
    constexpr auto drop = +[](void* ptr) noexcept {
        DropFields(ptr, DropsNativeFields);
        if constexpr (!DropsNativeFields) static_cast<Record*>(ptr)->~Record();
    };
    return make_record<Types, Methods, drop>(nullptr, sizeof(Record),
        [](void* dst, const void*) { ::new (dst) Record(model_storage::fields<Record>()); });
}

template<class Field>
inline void destroy_field(Field& field) noexcept { field.~Field(); }

inline control* identify(control* c, const char* const* types, const method_entry* methods) noexcept {
    static_cast<allocation*>(c)->methods = methods;
    static_cast<allocation*>(c)->types = types;
    return c;
}
inline const erased_method* lookup(control* c, const char* id) {
    if (!c) scpp::throw_invalid_object_cast();
    auto p = dynamic_record(c) ? descriptor(c).methods
        : c->ops->dispose == allocation::dispose ? static_cast<allocation*>(c)->methods : nullptr;
    for (; p && p->id; ++p) if (p->id == id) return &p->method;
    scpp::throw_invalid_object_cast();
}
inline bool is_type(control* c, const char* id) noexcept {
    if (!c) return false;
    auto p = dynamic_record(c) ? descriptor(c).types
        : c->ops == &allocation::table ? static_cast<allocation*>(c)->types : nullptr;
    for (; p && *p; ++p) if (*p == id) return true;
    return false;
}
// A cast with a statically compatible target checks only the owner's presence.
inline void check_type(control* c, const char* id) {
    if (!c || (id && !is_type(c, id))) scpp::throw_invalid_object_cast();
}

inline void* require(control* c) {
    if (!c) scpp::throw_empty_owner();
    if (dynamic_record(c)) return dynamic_payload(c);
    if (c->ops->dispose != allocation::dispose) scpp::throw_invalid_object_cast();
    return static_cast<allocation*>(c)->payload;
}

// A native caller may supply a control from another backend.
inline const void* borrow_model(control* c, const char* id) {
    if (!c || !c->count) scpp::throw_empty_owner();
    if (c->ops != &allocation::table && !dynamic_record(c)) scpp::throw_invalid_object_cast();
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
struct scope_drop {
    control*& slot;
    void (*release)(control*) noexcept;
    ~scope_drop() { release(slot); }
};
}
#endif
