#pragma once

#include <scpp/carriers.hpp>
#include <scpp/exception.hpp>
#include <exception>

namespace scpp_ir {
using pending = std::exception_ptr;

// Empty source subclasses retain their prepared ancestry when transported as Exception.
struct tagged_exception : scpp::exception_payload {
    scpp::string ancestry;
    tagged_exception(const scpp::string& msg, scpp::int64 line, const scpp::string& file, const scpp::string& names)
        : exception_payload(msg, line, file), ancestry(names) {}
};

struct tagged_allocation final : scpp::application_control {
    union { tagged_exception payload; };
    tagged_allocation(const scpp::string& msg, scpp::int64 line, const scpp::string& file, const scpp::string& names)
        : application_control(ops), payload(msg, line, file, names) {}
    ~tagged_allocation() {}
    static void destroy(application_control* p) noexcept { static_cast<tagged_allocation*>(p)->payload.~tagged_exception(); }
    static void dispose(application_control* p) noexcept { delete static_cast<tagged_allocation*>(p); }
    static inline constexpr lifecycle ops{destroy, dispose};
};

inline scpp::exception make_error(const scpp::string& msg, const scpp::string& file, scpp::int64 line, const scpp::string& ancestry) {
    if (!ancestry.size()) return scpp::exception(msg, line, file);
    auto* storage = new tagged_allocation(msg, line, file, ancestry);
    scpp::exception result;
    result.ptr = storage;
    result.view = &storage->payload;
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
    } catch (...) { return false; }
}
}
