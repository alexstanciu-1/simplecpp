#include <scpp/vectors.hpp>
#include <chrono>
#include <cstdio>
#include <cstdlib>

#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
using numbers = int64_t(const scpp::vector_int64&);
using words = int64_t(const scpp::vector_string&);
numbers fn_b0, fn_b1, fn_b2, fn_b3, fn_b4, fn_b6;
words fn_b5, fn_b7, fn_b8;
}
#ifdef CPP
using namespace scpp_scalar;
#endif

template<class F, class T> void sample(F call, const T& value, int64_t expected, int width = 1) {
    const int n = width == 1 ? 50000 : 1000000 / width;
    int64_t sum = 0;
    auto start = std::chrono::steady_clock::now();
    for (int i = 0; i < n; ++i) sum += call(value);
    double ns = std::chrono::duration<double, std::nano>(std::chrono::steady_clock::now() - start).count();
    if (sum != expected * n) std::abort();
    std::printf("%.3f ", ns / n / width);
}

int main(int argc, char** argv) {
    int seed = argc > 1 ? std::atoi(argv[1]) : 1;
    scpp::vector_int64 a;
    scpp::vector_string b;
    for (int i = 0; i < 4096; ++i) a.append(int64_t(seed + i));
    constexpr char text[] = "a string longer than a short string slot";
    b.append(scpp::string{text});
    sample(fn_b0, a, 4096);
    sample(fn_b1, a, seed + 3);
    sample(fn_b2, a, 4096LL * seed + 4096LL * 4095 / 2, 4096);
    sample(fn_b3, a, seed + 4095, 4096);
    sample(fn_b4, a, seed + 4095, 4096);
    sample(fn_b5, b, sizeof(text) - 1);
    sample(fn_b6, a, 1);
    sample(fn_b7, b, 1);
    sample(fn_b8, b, 32, 32);
    std::puts("");
}
