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
driver fn_b0, fn_b1, fn_b2, fn_b3, fn_b4, fn_b5, fn_b6, fn_b7, fn_b8;
}
#ifdef CPP
using namespace scpp_scalar;
#endif

int main(int argc, char** argv) {
    using clock = std::chrono::steady_clock;
    const int64_t seed = argc > 1 ? std::atoi(argv[1]) : 77;
    driver* calls[] = {fn_b0, fn_b1, fn_b2, fn_b3, fn_b4, fn_b5, fn_b6, fn_b7, fn_b8};
    constexpr int64_t n = 250000;
    for (int j = 0; j < 9; ++j) {
        auto call = calls[j];
        int64_t sum = 0;
        auto start = clock::now();
        for (int64_t i = 0; i < n; ++i) sum += call((i + seed) & 127);
        auto ns = std::chrono::duration<double, std::nano>(clock::now() - start).count();
        int64_t expected = 0;
        for (int64_t i = 0; i < n; ++i) expected += ((i + seed) & 127) + 10;
        if (sum != expected) return j + 1;
        std::printf("%.3f ", ns / n);
    }
    std::puts("");
}
