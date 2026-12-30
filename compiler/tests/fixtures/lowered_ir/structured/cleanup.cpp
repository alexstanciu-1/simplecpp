#include <scpp/php/string.hpp>
#include <scpp/entry.hpp>
#include <scpp/cli/argument_count.hpp>
#include <scpp/string/type.hpp>
#include <scpp/exception.hpp>
#include <scpp/output.hpp>
SCPP_REQUIRE_ENTRY_TARGET(31);
namespace  {
struct cleanup_r_Outer {
    ~cleanup_r_Outer() noexcept { drop(); }
    static void drop() noexcept {
        scpp::echo_bytes("O", 1);
    }
};
struct cleanup_r_Inner {
    ~cleanup_r_Inner() noexcept { drop(); }
    static void drop() noexcept {
        scpp::echo_bytes("I", 1);
    }
};
struct cleanup_r_Last {
    ~cleanup_r_Last() noexcept { drop(); }
    static void drop() noexcept {
        scpp::echo_bytes("L", 1);
    }
};
struct cleanup_r_Callee {
    ~cleanup_r_Callee() noexcept { drop(); }
    static void drop() noexcept {
        scpp::echo_bytes("C", 1);
    }
};
int64_t fn_exercise(int64_t p0);
void fn_fail_inside();
int64_t fn_fail_predicate();
int entry() {
    const int64_t v0 = scpp::cli::argument_count();
    const int64_t v1 = v0 - INT64_C(2);
    const int64_t v2 = fn_exercise(v1);
    return scpp::entry_exit_checked(v2);
}
void fn_fail_inside() {
    {
    cleanup_r_Callee guard_guard0{};
    scpp::throw_exception(scpp::make_exception(scpp::string{"callee failure", 14}, 9, "compiler/tests/fixtures/lowered_ir/structured/cleanup.phs"));
    }
    return;
}
int64_t fn_fail_predicate() {
    fn_fail_inside();
    return INT64_C(0);
}
int64_t fn_exercise([[maybe_unused]] int64_t p0) {
    [[maybe_unused]] int64_t s0;
    [[maybe_unused]] int64_t s1;
    [[maybe_unused]] int64_t s2;
    [[maybe_unused]] int64_t s5;
    s0 = p0;
    for (s1 = INT64_C(0); s1 < INT64_C(2); ++s1) {
        {
            cleanup_r_Outer guard_guard0{};
            for (s2 = INT64_C(0); s2 < INT64_C(2); ++s2) {
                cleanup_r_Inner guard_guard1{};
                if (s0 == INT64_C(2)) {
                    scpp::throw_exception(scpp::make_exception(scpp::string{"before last", 11}, 18, "compiler/tests/fixtures/lowered_ir/structured/cleanup.phs"));
                }
                cleanup_r_Last guard_guard2{};
                if (s0 == INT64_C(3)) {
                    fn_fail_inside();
                }
                if (s0 == INT64_C(5)) {
                    scpp::echo_bytes("A\000B", 3);
                    return INT64_C(74);
                }
                if (s0 == INT64_C(6)) {
                    {
                    scpp::string s4 = scpp::string{"A\000B", 3};
                    scpp::string s3 = ::scpp::php::str_repeat(s4, INT64_C(64));
                    scpp::echo_string(s3);
                    }
                    return INT64_C(75);
                }
                if (s0 == INT64_C(7)) {
                    s5 = (INT64_C(6) - s0);
                    {
                    scpp::string s7 = scpp::string{"A\000B", 3};
                    [[maybe_unused]] const int64_t v7 = s5;
                    scpp::string s6 = ::scpp::php::str_repeat(s7, v7);
                    scpp::echo_string(s6);
                    }
                    return INT64_C(76);
                }
                if (s0 == INT64_C(8) && fn_fail_predicate() > INT64_C(0)) {
                    return INT64_C(80);
                }
                if (s0 == INT64_C(4)) {
                    return INT64_C(73);
                }
                if (s2 == INT64_C(1)) {
                    [[maybe_unused]] const int64_t v12 = s1;
                    if (v12 == s0) {
                        scpp::throw_exception(scpp::make_exception(scpp::string{"inner failure", 13}, 27, "compiler/tests/fixtures/lowered_ir/structured/cleanup.phs"));
                    }
                    goto advance0;
                }
            }
            return INT64_C(99);
        }
    advance0: ;
    }
    return INT64_C(17);
}
}
int main(int argc, char** argv) { return scpp::run_entry_with_exceptions(entry, argc, argv); }
