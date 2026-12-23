#ifndef SCPP_IR_NATIVE_ERRORS_HPP
#define SCPP_IR_NATIVE_ERRORS_HPP

#include <scpp/carriers.hpp>
#include <scpp/exception.hpp>
#include <exception>
#include <new>
#include <string_view>

namespace scpp_ir {
using pending = std::exception_ptr;

// Empty source subclasses retain their prepared ancestry when transported as Exception.
struct tagged_exception : scpp::exception_payload {
    scpp::string ancestry;
    tagged_exception(const scpp::string& msg, scpp::int64 line, const scpp::string& file, const scpp::string& names)
        : exception_payload(msg, line, file), ancestry(names) {}
};

inline std::string_view exception_source_name(const scpp::exception& value) noexcept {
    if (const auto* tagged = dynamic_cast<const tagged_exception*>(value.view)) {
        const std::string_view names{tagged->ancestry.data(), static_cast<std::size_t>(tagged->ancestry.size())};
        return names.substr(0, names.find('|'));
    }
    return "Exception";
}

// A source allocation exposes its concrete field record through the runtime exception view.
struct field_exception : tagged_exception {
    using tagged_exception::tagged_exception;
    virtual void* field_storage(const char* layout) noexcept = 0;
};

inline void* exception_fields(const scpp::exception& value, const char* layout) {
    if (!value.view) scpp::throw_empty_owner();
    auto* payload = dynamic_cast<field_exception*>(value.view);
    if (payload) {
        if (auto* fields = payload->field_storage(layout)) return fields;
    }
    scpp::throw_invalid_object_cast();
}

// Source fields occupy the tail of the same allocation as the exception view.
using init_error_fields = void (*)(void*, void*) noexcept;
using drop_error_fields = void (*)(void*) noexcept;

struct record_field_exception final : field_exception {
    const char* layout;
    void* fields;
    drop_error_fields drop;
    record_field_exception(const scpp::string& msg, scpp::int64 line, const scpp::string& file,
                           const scpp::string& ancestry, const char* layout, void* fields, drop_error_fields drop)
        : field_exception(msg, line, file, ancestry), layout(layout), fields(fields), drop(drop) {}
    ~record_field_exception() override { if (drop) drop(fields); }
    void* field_storage(const char* requested) noexcept override {
        return __builtin_strcmp(layout, requested) == 0 ? fields : nullptr;
    }
};

template<class Payload> struct exception_allocation final : scpp::application_control {
    union { Payload payload; };
    template<class... Args> explicit exception_allocation(Args&&... args)
        : application_control(ops), payload(static_cast<Args&&>(args)...) {}
    ~exception_allocation() {}
    static void destroy(application_control* p) noexcept { static_cast<exception_allocation*>(p)->payload.~Payload(); }
    static void dispose(application_control* p) noexcept { auto* block = static_cast<exception_allocation*>(p); block->~exception_allocation(); ::operator delete(block); }
    static inline constexpr lifecycle ops{destroy, dispose};
};

inline scpp::exception make_error(const scpp::string& msg, const scpp::string& file, scpp::int64 line, const scpp::string& ancestry) {
    if (!ancestry.size()) return scpp::exception(msg, line, file);
    auto* storage = new exception_allocation<tagged_exception>(msg, line, file, ancestry);
    scpp::exception result;
    result.ptr = storage;
    result.view = &storage->payload;
    return result;
}

inline scpp::exception make_field_error(const scpp::string& msg, const scpp::string& file,
                                        scpp::int64 line, const scpp::string& ancestry,
                                        const char* layout, __SIZE_TYPE__ bytes,
                                        init_error_fields init = nullptr, drop_error_fields drop = nullptr) {
    using block = exception_allocation<record_field_exception>;
    static_assert(alignof(block) >= alignof(scpp::int64));
    auto* raw = ::operator new(sizeof(block) + bytes);
    void* fields = static_cast<unsigned char*>(raw) + sizeof(block);
    block* storage;
    try {
        storage = ::new (raw) block(msg, line, file, ancestry, layout, fields, drop);
    } catch (...) {
        ::operator delete(raw);
        throw;
    }
    if (init) init(fields, nullptr);
    else __builtin_memset(fields, 0, bytes);
    scpp::exception result;
    result.ptr = storage;
    result.view = &storage->payload;
    return result;
}

template<class Record, drop_error_fields Drop = nullptr>
scpp::exception make_record_error(const scpp::string& msg, const scpp::string& file,
                                  scpp::int64 line, const scpp::string& ancestry, const char* layout) {
    static_assert(alignof(Record) <= alignof(exception_allocation<record_field_exception>));
    static_assert(noexcept(Record{}));
    return make_field_error(msg, file, line, ancestry, layout, sizeof(Record),
        +[](void* fields, void*) noexcept { ::new (fields) Record{}; },
        +[](void* fields) noexcept {
            if constexpr (Drop != nullptr) Drop(fields);
            static_cast<Record*>(fields)->~Record();
        });
}

// A weak slot retains only the control. Recover the concrete view while it is live.
inline void observe_error(scpp::application_control*& target, const scpp::exception& source) noexcept {
    auto* previous = target;
    target = source.ptr;
    if (target) target->retain_weak();
    if (previous) previous->release_weak();
}

inline scpp::exception lock_error(scpp::application_control* control) {
    scpp::exception result;
    if (!control || !control->count) return result;
    using tagged = exception_allocation<tagged_exception>;
    using record = exception_allocation<record_field_exception>;
    if (control->ops == &tagged::ops) result.view = &static_cast<tagged*>(control)->payload;
    else if (control->ops == &record::ops) result.view = &static_cast<record*>(control)->payload;
    else scpp::throw_invalid_object_cast();
    control->retain_strong();
    result.ptr = control;
    return result;
}

inline bool matches(const pending& original, const scpp::string& type, scpp::exception& binding) {
    try { std::rethrow_exception(original); }
    catch (const scpp::exception& value) {
        if (type.size()) {
            auto* tagged = dynamic_cast<const tagged_exception*>(value.view);
            if (!tagged) return false;
            const auto& names = tagged->ancestry;
            bool found = false;
            for (scpp::int64 first = 0, end = 0; end <= names.size(); ++end) {
                if (end < names.size() && names.data()[end] != '|') continue;
                if (end - first == type.size() && !__builtin_memcmp(names.data() + first, type.data(), type.size())) { found = true; break; }
                first = end + 1;
            }
            if (!found) return false;
        }
        binding = value;
        return true;
#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
    } catch (const scpp_boot::failure& error) {
        // Explicit language throws and public buffer checks are catchable.
        // Other provider failures cross this handler without materialization.
        if (type.size()) return false;
        using reason = scpp_boot::reason;
        switch (error.code) {
        case reason::literal:
        case reason::full:
        case reason::index:
        case reason::truncate:
        case reason::capacity:
            break;
        default:
            return false;
        }
        binding = scpp::make_exception(scpp::string{error.message, static_cast<scpp::int64>(error.length)},
                                       error.line, error.file);
        return true;
#endif
    } catch (...) { return false; }
}
}

#endif
