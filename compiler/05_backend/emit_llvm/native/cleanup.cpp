#include <stdexcept>
#include <scpp/conversions.hpp>
#include <scpp/exception.hpp>
#include <scpp/output.hpp>
#include <scpp/string.hpp>

#include "integer_error.hpp"

#include "cursor_cleanup.inc"

extern "C" [[noreturn]] void scpp_cleanup_throw(const char* message, int64_t size, int64_t line, const char* file) {
    scpp::throw_exception(scpp::make_exception(scpp::string{message, size}, line, file));
}

extern "C" void scpp_output_php_bool(int64_t value) {
    scpp::echo_php_bool(value != 0);
}

#include "output_repeat.inc"

extern "C" [[noreturn]] void scpp_byte_bounds_failure() {
    throw std::out_of_range("sequence_index_out_of_range");
}

#include "string_operations.inc"
#include "string_output.inc"

extern "C" int64_t scpp_checked_byte(int64_t value) {
    return scpp::checked_int64_to_uint8(value);
}
