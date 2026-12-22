#include <scpp/string.hpp>
#include <scpp/output.hpp>
#include "../../compiler/05_backend/emit_llvm/native/string_operations.inc"
#include "../../compiler/05_backend/emit_llvm/native/key_hash.inc"
#include <scpp/detail/vector_application_storage.hpp>

// Compact buffers borrow the SDK's own canonical string lifetime operations.
extern "C" const scpp::detail::element_layout g_buffer_string = scpp::detail::vector_element_layout<scpp::string>;
