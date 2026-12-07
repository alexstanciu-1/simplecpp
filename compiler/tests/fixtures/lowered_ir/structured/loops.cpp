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
int64_t fn_total(int64_t p0) {
    int64_t s0;
    int64_t s1;
    int64_t s2;
    const int64_t v0 = g_base;
    s0 = p0;
    s1 = v0;
    for (s2 = INT64_C(0); s2 < s0; ++s2) {
        const int64_t v1 = s1;
        s1 = (v1 + s2);
    }
    return s1;
}
int64_t fn_nested(int64_t p0) {
    r_Counter s0;
    int64_t s1;
    int64_t s2;
    int64_t s3;
    auto& v0 = s0.f_visits;
    v0 = INT64_C(0);
    s1 = p0;
    for (s2 = INT64_C(0); s2 < s1; ++s2) {
        {
            const int64_t v1 = s2;
            scpp::vector_int64 v2;
            v2.append(v1);
            v2.append(INT64_C(1));
            for (s3 = INT64_C(0); s3 < INT64_C(2); ++s3) {
                const int64_t v3 = s3;
                scpp::vector_int64 v4;
                v4.append(v3);
                v4.append(INT64_C(2));
                auto& v5 = s0.f_visits;
                auto& v6 = s0.f_visits;
                const int64_t v7 = v6;
                const int64_t v8 = v2.at(INT64_C(1));
                const int64_t v9 = v7 + v8;
                const int64_t v10 = v4.at(INT64_C(1));
                v5 = (v9 + v10);
                if (s3 == INT64_C(1)) {
                    goto advance0;
                }
            }
            auto& v13 = s0.f_visits;
            auto& v14 = s0.f_visits;
            v13 = (v14 + INT64_C(100));
        }
    advance0: ;
    }
    auto& v17 = s0.f_visits;
    return v17;
}
}
int main(int argc, char** argv) { return scpp::run_entry_with_exceptions(entry, argc, argv); }
