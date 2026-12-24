#include "decimal.hpp"
#include <algorithm>
#include <charconv>
#include <cmath>
#include <cstdio>
#include <limits>
#include <stdexcept>
#include <string>

namespace {
long long written(char* begin, std::to_chars_result result) {
    return result.ec == std::errc{} ? result.ptr - begin : -1;
}
}

extern "C" long long scpp_decimal_fixed(double value, char* out, std::size_t n) {
    if (!n) return -1;
    return written(out, std::to_chars(out, out + n, std::fabs(value), std::chars_format::fixed));
}

extern "C" long long scpp_decimal_exact(double value, char* out, std::size_t n) {
    if (!n) return -1;
    if (!std::isfinite(value) || value == std::trunc(value)) return scpp_decimal_fixed(value, out, n);
    int exponent;
    std::frexp(value, &exponent);
    const int places = std::min(1074, std::numeric_limits<double>::digits - exponent);
    return written(out, std::to_chars(out, out + n, std::fabs(value), std::chars_format::fixed, places));
}

extern "C" long long scpp_decimal_general(double value, char* out, std::size_t n, long long precision) {
    if (!n || precision < 1 || precision > 1074) return -1;
    return written(out, std::to_chars(out, out + n, std::isnan(value) ? std::fabs(value) : value,
                                      std::chars_format::general, static_cast<int>(precision)));
}

extern "C" long long scpp_decimal_max_size() {
    return std::min<std::size_t>(std::string{}.max_size(), std::numeric_limits<long long>::max());
}

extern "C" long long scpp_decimal_too_large() {
    throw std::length_error("number_format_too_large");
}

extern "C" long long scpp_decimal_nan_warning() {
    return std::fputs("Warning: unexpected NAN value was coerced to string\n", stderr);
}
