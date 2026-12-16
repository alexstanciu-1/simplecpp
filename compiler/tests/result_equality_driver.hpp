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
    auto fails = [](auto op) {
        try { op(); }
        catch (const std::runtime_error& error) { return std::string_view(error.what()) == "carrier_no_value"; }
        return false;
    };
    auto check = [&](result_int64& a, result_int64& b, bool equal = false) {
        auto ea = a.has_error() ? a.error() : scpp::exception{};
        auto eb = b.has_error() ? b.error() : scpp::exception{};
        const auto x = a.has_value() ? a.value() : 0;
        const auto y = b.has_value() ? b.value() : 0;
        if (a.has_error() || b.has_error()) {
            return fails([&] { scpp_scalar::fn_ordinary(ea, x, eb, y); })
                && fails([&] { scpp_scalar::fn_different(ea, x, eb, y); })
                && fails([&] { scpp_scalar::fn_identical(ea, x, eb, y); })
                && fails([&] { scpp_scalar::fn_distinct(ea, x, eb, y); });
        }
        return scpp_scalar::fn_ordinary(ea, x, eb, y) == equal && scpp_scalar::fn_different(ea, x, eb, y) == !equal
            && scpp_scalar::fn_identical(ea, x, eb, y) == equal && scpp_scalar::fn_distinct(ea, x, eb, y) == !equal;
    };
    scpp::result_string text_failure{scpp::error_t{string{"m\0a", 3}, int64{7}, string{"f\0a", 3}}};
    if (!check(zero, zero, true) || !check(zero, one)) return 81;
    if (!check(zero, empty) || !check(empty, zero)) return 82;
    if (!check(first, same) || !check(empty, independent_empty)) return 83;
    if (!check(first, message) || !check(first, file)
        || !check(first, line)) return 84;
    auto blank = empty.error(), left = first.error(), right = text_failure.error(), other = file.error();
    scpp::exception success{};
    if (!fails([&] { scpp_scalar::fn_error_peers(blank); })) return 87;
    if (!fails([&] { scpp_scalar::fn_cross_error(left, right); })
        || !fails([&] { scpp_scalar::fn_cross_error(other, right); })
        || !fails([&] { scpp_scalar::fn_cross_error(success, right); })) return 88;
    return scpp_scalar::entry();
}
