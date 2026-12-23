#include "boot.hpp"
#include <scpp/string.hpp>
#include <scpp/output.hpp>

extern "C" void scpp_output_php_bool(int64_t value) {
    scpp::echo_php_bool(value != 0);
}
#include "../../compiler/05_backend/emit_llvm/native/string_operations.inc"
#include "../../compiler/05_backend/emit_llvm/native/pending.inc"
#include "../../compiler/05_backend/emit_llvm/native/fixed_index.inc"

#ifdef SCPP_SDK_SOURCE_EXCEPTIONS
#include <scpp/fixed_array.hpp>
#else
void scpp::throw_fixed_array_bounds() {
    scpp_ir::buffer_failure(4);
}
#endif

#include <scpp/detail/vector_application_storage.hpp>

// Compact buffers borrow the SDK's own canonical string lifetime operations.
extern "C" const scpp::detail::element_layout g_buffer_string = scpp::detail::vector_element_layout<scpp::string>;

#include <scpp/conversions.hpp>
#include <scpp/detail/qualification_scalar.hpp>
#include "../../compiler/05_backend/emit_llvm/native/integer_error.hpp"

namespace scpp {
#define SDK_NARROW(T) T checked_int64_to_##T(int64 value) { return detail::checked_integer_cast<T>(value); }
SDK_NARROW(int8)
SDK_NARROW(uint8)
SDK_NARROW(int16)
SDK_NARROW(uint16)
SDK_NARROW(int32)
SDK_NARROW(uint32)
SDK_NARROW(uint64)
#undef SDK_NARROW
}

extern "C" [[noreturn]] void scpp_byte_bounds_failure() {
    scpp_ir::buffer_failure(4);
}

extern "C" void scpp_string_push(scpp::string* target, int64_t byte) {
    if (static_cast<uint64_t>(byte) > UINT8_MAX) scpp_byte_bounds_failure();
    target->push(static_cast<uint8_t>(byte));
}

extern "C" void scpp_string_append_range(scpp::string* target, const scpp::string* source,
                                          int64_t start, int64_t count) {
    target->append(*source, start, count);
}
