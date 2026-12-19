#include <scpp/vectors.hpp>
#include <scpp/hashes.hpp>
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
using table = int64_t(const scpp::hash_int64_int64&);
using names = int64_t(const scpp::hash_int64_string&);
numbers fn_b0, fn_b1, fn_b2;
words fn_b3, fn_b4;
table fn_b5, fn_b6;
names fn_b7, fn_b8;
}
#ifdef CPP
using namespace scpp_scalar;
#endif

template<class F, class T> void sample(F call, const T& value, int64_t expected) {
    constexpr int n = 50000;
    int64_t sum = 0;
    auto start = std::chrono::steady_clock::now();
    for (int i = 0; i < n; ++i) sum += call(value);
    double ns = std::chrono::duration<double, std::nano>(std::chrono::steady_clock::now() - start).count();
    if (sum != expected * n) std::abort();
    std::printf("%.3f ", ns / n);
}

int main(int argc, char** argv) {
    int seed = argc > 1 ? std::atoi(argv[1]) : 1;
    scpp::vector_int64 a;
    scpp::vector_string b;
    scpp::hash_int64_int64 h;
    scpp::hash_int64_string s;
    for (int i = 0; i < 8; ++i) {
        a.append(int64_t(seed + i));
        b.append(scpp::string{"a string longer than a short string slot"});
        h.set(int64_t(i), int64_t(seed + i));
    }
    s.set(scpp::string{"key"}, int64_t(seed));
    sample(fn_b0, a, 1);
    sample(fn_b1, a, seed);
    sample(fn_b2, a, seed);
    sample(fn_b3, b, 1);
    sample(fn_b4, b, 8);
    sample(fn_b5, h, 2);
    sample(fn_b6, h, seed);
    sample(fn_b7, s, 2);
    sample(fn_b8, s, seed);
    std::puts("");
}
