#include <scpp/entry.hpp>
#include <scpp/cli/argument_count.hpp>
#include <scpp/exception.hpp>
#include <scpp/output.hpp>
SCPP_REQUIRE_ENTRY_TARGET(31);
namespace  {
struct r_Outer {
    ~r_Outer() noexcept {
        scpp::echo_bytes("O", 1);
    }
};
struct r_Inner {
    ~r_Inner() noexcept {
        scpp::echo_bytes("I", 1);
    }
};
struct r_Last {
    ~r_Last() noexcept {
        scpp::echo_bytes("L", 1);
    }
};
struct r_Callee {
    ~r_Callee() noexcept {
        scpp::echo_bytes("C", 1);
    }
};
int64_t fn_exercise(int64_t p0);
void fn_fail_inside();
int entry() {
    const int64_t v0 = scpp::cli::argument_count();
    const int64_t v1 = v0 - INT64_C(2);
    const int64_t v2 = fn_exercise(v1);
    return scpp::entry_exit_checked(v2);
}
void fn_fail_inside() {
    {
    r_Callee guard0{};
    scpp::throw_exception(scpp::make_exception(scpp::string{"callee failure", 14}, 9, "compiler/tests/fixtures/lowered_ir/structured/cleanup.phs"));
    }
    return;
}
int64_t fn_exercise(int64_t p0) {
    int64_t s0;
    int64_t s1;
    int64_t s2;
    s0 = p0;
    for (s1 = INT64_C(0); s1 < INT64_C(2); ++s1) {
        {
            r_Outer guard0{};
            for (s2 = INT64_C(0); s2 < INT64_C(2); ++s2) {
                r_Inner guard1{};
                const int64_t v0 = s0;
                if (v0 == INT64_C(2)) {
                    scpp::throw_exception(scpp::make_exception(scpp::string{"before last", 11}, 17, "compiler/tests/fixtures/lowered_ir/structured/cleanup.phs"));
                }
                r_Last guard2{};
                const int64_t v1 = s0;
                if (v1 == INT64_C(3)) {
                    fn_fail_inside();
                }
                const int64_t v2 = s0;
                if (v2 == INT64_C(5)) {
                    scpp::echo_bytes("A\000B", 3);
                    return INT64_C(74);
                }
                const int64_t v3 = s0;
                if (v3 == INT64_C(4)) {
                    return INT64_C(73);
                }
                const int64_t v4 = s2;
                if (v4 == INT64_C(1)) {
                    const int64_t v5 = s1;
                    const int64_t v6 = s0;
                    if (v5 == v6) {
                        scpp::throw_exception(scpp::make_exception(scpp::string{"inner failure", 13}, 23, "compiler/tests/fixtures/lowered_ir/structured/cleanup.phs"));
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
