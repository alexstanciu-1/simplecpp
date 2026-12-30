#pragma once
#include <cstddef>

extern "C" {
long long scpp_decimal_fixed(double, char*, std::size_t);
long long scpp_decimal_exact(double, char*, std::size_t);
long long scpp_decimal_general(double, char*, std::size_t, long long);
long long scpp_decimal_max_size();
long long scpp_text_invalid_argument(const char*, std::size_t);
long long scpp_text_length_error(const char*, std::size_t);
long long scpp_decimal_nan_warning();
}
