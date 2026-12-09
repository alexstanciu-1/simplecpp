#include <scpp/entry.hpp>
#include <scpp/vectors.hpp>
#include <scpp/cli/argument_count.hpp>
SCPP_REQUIRE_ENTRY_TARGET(31);
namespace  {
struct r_Counter {
    int64_t f_visits;
};
int64_t g_base = INT64_C(2);
int64_t fn_total(int64_t p0);
int64_t fn_nested(int64_t p0);
int entry() {
    const int64_t v0 = scpp::cli::argument_count();
    const int64_t v1 = v0 - INT64_C(1);
    const int64_t v2 = fn_total(v1);
    const int64_t v3 = fn_nested(v1);
    return scpp::entry_exit_checked((v2 + v3));
}
int64_t fn_total([[maybe_unused]] int64_t p0) {
    [[maybe_unused]] int64_t s0;
    [[maybe_unused]] int64_t s1;
    [[maybe_unused]] int64_t s2;
    [[maybe_unused]] const int64_t v0 = g_base;
    s0 = p0;
    s1 = v0;
    for (s2 = INT64_C(0); s2 < s0; ++s2) {
        [[maybe_unused]] const int64_t v1 = s1;
        s1 = (v1 + s2);
    }
    return s1;
}
int64_t fn_nested([[maybe_unused]] int64_t p0) {
    [[maybe_unused]] r_Counter s0;
    [[maybe_unused]] int64_t s1;
    [[maybe_unused]] int64_t s2;
    [[maybe_unused]] int64_t s4;
    [[maybe_unused]] auto& v0 = s0.f_visits;
    v0 = INT64_C(0);
    s1 = p0;
    for (s2 = INT64_C(0); s2 < s1; ++s2) {
        {
            scpp::vector_int64 s3;
            [[maybe_unused]] const int64_t v1 = s2;
            s3.append(v1);
            s3.append(INT64_C(1));
            for (s4 = INT64_C(0); s4 < INT64_C(2); ++s4) {
                scpp::vector_int64 s5;
                [[maybe_unused]] const int64_t v2 = s4;
                s5.append(v2);
                s5.append(INT64_C(2));
                [[maybe_unused]] auto& v3 = s0.f_visits;
                [[maybe_unused]] auto& v4 = s0.f_visits;
                [[maybe_unused]] const int64_t v5 = v4;
                [[maybe_unused]] const int64_t v6 = s3.at(INT64_C(1));
                const int64_t v7 = v5 + v6;
                [[maybe_unused]] const int64_t v8 = s5.at(INT64_C(1));
                v3 = (v7 + v8);
                if (s4 == INT64_C(1)) {
                    goto advance0;
                }
            }
            [[maybe_unused]] auto& v11 = s0.f_visits;
            [[maybe_unused]] auto& v12 = s0.f_visits;
            v11 = (v12 + INT64_C(100));
        }
    advance0: ;
    }
    [[maybe_unused]] auto& v15 = s0.f_visits;
    return v15;
}
}
int main(int argc, char** argv) { return scpp::run_entry_with_exceptions(entry, argc, argv); }
