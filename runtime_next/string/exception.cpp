#include "errors.hpp"
#include <scpp/output.hpp>
#include "../../compiler/05_backend/emit_llvm/native/cursor_cleanup.inc"
#include <sequence/exception_impl.hpp>
#include "../../compiler/05_backend/emit_llvm/native/exception.inc"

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
