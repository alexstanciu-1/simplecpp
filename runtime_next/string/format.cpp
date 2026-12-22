#include <scpp/string.hpp>
#include "../../runtime/src/sequence/sequence_semantics.hpp"

#ifndef SCPP_SDK_SCALAR_TEXT
scpp::string scpp::str::format_int64(int64_t value) {
    char bytes[128];
    return {bytes, static_cast<int64_t>(scpp::detail::format_decimal_into(value, bytes))};
}

scpp::string scpp::str::format_bool(bool value) {
    const auto bytes = scpp::detail::boolean_text(value);
    return {bytes.data(),static_cast<int64_t>(bytes.size())};
}
scpp::string scpp::str::format_uint8(uint8_t value) { return format_int64(value); }
scpp::string scpp::str::repeat(const string& value,int64_t count) {
    auto bytes = scpp::detail::repeat_bytes({value.data(),static_cast<size_t>(value.size())},count);
    return {bytes.data(),static_cast<int64_t>(bytes.size())};
}

#endif
#include <scpp/output.hpp>
#include "../../compiler/05_backend/emit_llvm/native/string_output.inc"
#include "../../compiler/05_backend/emit_llvm/native/output_repeat.inc"
