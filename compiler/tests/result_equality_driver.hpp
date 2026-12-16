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
        auto ea = a.has_error() ? a.error() : scpp::exception{};
        auto eb = b.has_error() ? b.error() : scpp::exception{};
        const auto x = a.has_value() ? a.value() : 0;
        const auto y = b.has_value() ? b.value() : 0;
        return scpp_scalar::fn_ordinary(ea, x, eb, y) == equal && scpp_scalar::fn_different(ea, x, eb, y) == !equal
            && scpp_scalar::fn_identical(ea, x, eb, y) == identical && scpp_scalar::fn_distinct(ea, x, eb, y) == !identical;
    };
    scpp::result_string text_failure{scpp::error_t{string{"m\0a", 3}, int64{7}, string{"f\0a", 3}}};
    if (!check(zero, zero, true, true) || !check(zero, one, false, false)) return 81;
    if (!check(zero, empty, false, false) || !check(empty, zero, false, false)) return 82;
    if (!check(first, same, true, true) || !check(empty, independent_empty, true, true)) return 83;
    if (!check(first, message, true, false) || !check(first, file, true, false)
        || !check(first, line, true, false)) return 84;
    auto blank = empty.error(), left = first.error(), right = text_failure.error(), other = file.error();
    scpp::exception success{};
    if (scpp_scalar::fn_error_peers(blank)) return 87;
    if (!scpp_scalar::fn_cross_error(left, right) || scpp_scalar::fn_cross_error(other, right)
        || scpp_scalar::fn_cross_error(success, right)) return 88;
    return scpp_scalar::entry();
}
