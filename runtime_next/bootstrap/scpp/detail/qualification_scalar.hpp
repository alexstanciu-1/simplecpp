#pragma once
#include <cstdint>
#include <stdexcept>

// Host-only argument-order qualification for a scalar SDK installation.
namespace scpp::detail {
inline std::int64_t integer_divide(std::int64_t a, std::int64_t b) {
    if (!b) throw std::domain_error("division_by_zero");
    return static_cast<std::int64_t>(static_cast<__int128>(a) / b);
}
inline std::int64_t integer_remainder(std::int64_t a, std::int64_t b) {
    if (!b) throw std::domain_error("modulo_by_zero");
    return static_cast<std::int64_t>(static_cast<__int128>(a) % b);
}
}
