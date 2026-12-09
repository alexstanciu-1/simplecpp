#include "allocation_probe.hpp"

// Lowered comparator definitions precede this native caller in the generated fixture.
int test_result_equality() {
    using scpp::int64;
    using scpp::result_int64;
    using scpp::string;
    auto failure = [](const char* message, const char* file, int64 line) {
        return result_int64{scpp::error_t{string{message, 3}, line, string{file, 3}}};
    };
    result_int64 zero{}, one{int64{1}};
    auto first = failure("m\0a", "f\0a", 7);
    auto same = failure("m\0a", "f\0a", 7);
    auto message = failure("m\0b", "f\0a", 7);
    auto file = failure("m\0a", "f\0b", 7);
    auto line = failure("m\0a", "f\0a", 8);
    result_int64 empty{scpp::error_t{string{}}};
    result_int64 independent_empty{scpp::error_t{string{}}};
    auto check = [](result_int64& a, result_int64& b, bool equal, bool identical) {
        return scpp_scalar::fn_ordinary(a, b) == equal && scpp_scalar::fn_different(a, b) == !equal
            && scpp_scalar::fn_identical(a, b) == identical && scpp_scalar::fn_distinct(a, b) == !identical;
    };
    scpp::result_string text_failure{scpp::error_t{string{"m\0a", 3}, int64{7}, string{"f\0a", 3}}};
    const auto before = allocations.load();
    if (!check(zero, zero, true, true) || !check(zero, one, false, false)) return 81;
    if (!check(zero, empty, false, false) || !check(empty, zero, false, false)) return 82;
    if (!check(first, same, true, true) || !check(empty, independent_empty, true, true)) return 83;
    if (!check(first, message, true, false) || !check(first, file, true, false)
        || !check(first, line, true, false)) return 84;
    if (scpp_scalar::fn_error_peers(empty)) return 87;
    if (!scpp_scalar::fn_cross_error(first, text_failure) || scpp_scalar::fn_cross_error(file, text_failure)
        || scpp_scalar::fn_cross_error(zero, text_failure)) return 88;
    if (allocations.load() != before) return 86;
    if (scpp_scalar::fn_before_replace(first) || first.value() != 9) return 85;
    return scpp_scalar::entry();
}
