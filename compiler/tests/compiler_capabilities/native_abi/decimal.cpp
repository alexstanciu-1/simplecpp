#include "decimal.hpp"
#include <cassert>
#include <limits>
#include <string_view>
#include <stdexcept>

int main() {
    char bytes[1400];
    assert(scpp_decimal_fixed(12.5, nullptr, 0) < 0);
    assert(scpp_decimal_fixed(12.5, bytes, 2) < 0);
    assert(scpp_decimal_fixed(-12.5, bytes, 4) == 4);
    assert(std::string_view(bytes, 4) == "12.5");
    auto n = scpp_decimal_exact(std::numeric_limits<double>::denorm_min(), bytes, sizeof(bytes));
    assert(n == 1076 && bytes[n - 1] == '5');
    n = scpp_decimal_general(-0.0, bytes, sizeof(bytes), 14);
    assert(n == 2 && std::string_view(bytes, 2) == "-0");
    assert(scpp_decimal_general(0, bytes, sizeof(bytes), -1) < 0);
    try { scpp_text_invalid_argument("negative_string_repeat!", 22); return 1; }
    catch (const std::invalid_argument& e) { assert(std::string_view(e.what()) == "negative_string_repeat"); }
    try { scpp_text_length_error("number_format_too_large!", 23); return 1; }
    catch (const std::length_error& e) { assert(std::string_view(e.what()) == "number_format_too_large"); }
}
