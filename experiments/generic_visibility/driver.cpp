#include <chrono>
#include <cstdint>
#include <cstdio>
#include <cstdlib>

#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
using driver = int64_t(int64_t);
driver fn_bconstant, fn_bidentity, fn_bborrow, fn_bforward, fn_brepeat,
       fn_bdeep, fn_bpair, fn_bmixed, fn_bstring;
}
#ifdef CPP
using namespace scpp_scalar;
#endif

int main(int argc, char** argv) {
    using clock = std::chrono::steady_clock;
    const int64_t seed = argc > 1 ? std::atoi(argv[1]) : 77;
    driver* calls[] = {fn_bconstant, fn_bidentity, fn_bborrow, fn_bforward,
                       fn_brepeat, fn_bdeep, fn_bpair, fn_bmixed, fn_bstring};
    constexpr int64_t n = 250000;
    for (int j = 0; j < 9; ++j) {
        auto call = calls[j];
        int64_t sum = 0;
        auto start = clock::now();
        for (int64_t i = 0; i < n; ++i) sum += call(i + seed);
        auto ns = std::chrono::duration<double, std::nano>(clock::now() - start).count();
        auto expected = j == 0 || j == 8 ? n : j == 2 ? n * 12 : n * seed + n * (n - 1) / 2;
        if (sum != expected) return j + 1;
        std::printf("%.3f ", ns / n);
    }
    std::puts("");
}
