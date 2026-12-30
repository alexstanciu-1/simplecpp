#include <stdexcept>

// Only the failure edge crosses the native exception boundary.
extern "C" [[noreturn, gnu::used]] inline void scpp_generic_integer_error(int code) {
    if (code == 0) throw std::out_of_range("integer_cast_out_of_range");
    if (code == 3) throw std::domain_error("shift_count_out_of_range");
    throw std::domain_error(code == 1 ? "division_by_zero" : "modulo_by_zero");
}
