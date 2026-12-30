#include "sdk_value_error.hpp"
#include <string>
#include "errors.hpp"
#include <scpp/output.hpp>
#include <scpp/value_error.hpp>
#include "../../compiler/05_backend/emit_llvm/native/cursor_cleanup.inc"
#include <sequence/exception_impl.hpp>
#include "../../compiler/05_backend/emit_llvm/native/exception.inc"

// Only the native exception identity crosses this boundary. The caller owns validation.
extern "C" [[noreturn]] void scpp_sdk_value_error(const char* bytes, int64_t size, int64_t, const char*) {
    throw scpp::ValueError(std::string(bytes, static_cast<std::size_t>(size)));
}

extern "C" [[noreturn]] void scpp_sdk_exception_value_error(const scpp::exception* error) {
    const auto& text = error->get_message();
    scpp_sdk_value_error(text.data(), text.size(), 0, nullptr);
}

// Private provider guards unwind through finally without materializing a language exception.
extern "C" [[noreturn]] void scpp_sdk_runtime_guard(const char* bytes, int64_t size, int64_t line, const char* file) {
    scpp_boot::guard(bytes, size, line, file);
}

// The SDK facade exposes byte comparison directly. Both representations use
// message, source file and line for value equality, and the control for identity.
bool scpp::exception::same_identity(const exception& other) const noexcept {
    return view == other.view || (view && other.view && view->get_line() == other.view->get_line()
        && view->file().compare(other.view->file()) == 0
        && view->message().compare(other.view->message()) == 0);
}
