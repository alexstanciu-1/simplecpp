#include "frontend_host.hpp"
#include "../../../../runtime/src/output/string_frame.hpp"
#include "../../../06_native/binary64_literal.hpp"

#include <scpp/exception.hpp>
#include <stdexcept>

namespace App {
double host_parse_decimal_(scpp::string spelling) {
    try {
        return scpp::compiler::parse_decimal_literal(std::string(spelling.data(), static_cast<std::size_t>(spelling.size())));
    } catch (const std::out_of_range& error) {
        scpp::throw_exception(scpp::make_exception(scpp::string(error.what(), std::char_traits<char>::length(error.what()))));
    }
}

scpp::string host_cpp_binary64_(double value) {
    const auto literal = scpp::compiler::cpp_binary64_literal(value);
    return scpp::string(literal.data(), literal.size());
}

scpp::string host_decimal_literal_(scpp::string spelling) {
    return host_cpp_binary64_(host_parse_decimal_(spelling));
}
}

extern "C" void* scpp_llvm_host_parse_decimal(llvm_string_frame* frame, const scpp::string* spelling) {
    return frame->own(App::host_parse_decimal_(*spelling));
}

extern "C" void* scpp_llvm_host_cpp_binary64(llvm_string_frame* frame, const double* value) {
    return frame->own(App::host_cpp_binary64_(*value));
}

extern "C" void* scpp_llvm_host_decimal_literal(llvm_string_frame* frame, const scpp::string* spelling) {
    return frame->own(App::host_decimal_literal_(*spelling));
}
