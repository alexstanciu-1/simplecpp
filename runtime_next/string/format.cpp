#include <scpp/string.hpp>
#include "../../runtime/src/sequence/sequence_semantics.hpp"

scpp::string scpp::str::format_int64(int64_t value) {
    char bytes[128];
    return {bytes, static_cast<int64_t>(scpp::detail::format_decimal_into(value, bytes))};
}

#include <scpp/output.hpp>
#include "../../compiler/05_backend/emit_llvm/native/string_output.inc"
