#include <initializer_list>
#include <scpp/vectors.hpp>
#include <chrono>
#include <cstdio>
#include <cstdlib>

#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
using numbers = int64_t(scpp::vector_int64&);
using words = int64_t(scpp::vector_string&);
numbers fn_b0, fn_b1, fn_b2, fn_b3, fn_b4;
#ifdef INTEGER
numbers fn_b5, fn_b6, fn_b7, fn_b8;
#else
words fn_b5, fn_b6, fn_b7, fn_b8;
#endif
}
#ifdef CPP
using namespace scpp_scalar;
#endif

// Each timed call receives its own populated vector. Setup, validation and final release are untimed.
template<class V, class T> void sample(int64_t (*call)(V&), const T& fill, int64_t initial, int64_t capacity,
                                      int64_t expected, int64_t size, int64_t minimum) {
    constexpr int batch = 512, rounds = 16;
    double elapsed = 0;
    for (int r = 0; r < rounds; ++r) {
        V inputs[batch];
        for (auto& v : inputs) {
            v.reserve(capacity);
            v.resize(initial, fill);
        }
        int64_t sum = 0;
        auto start = std::chrono::steady_clock::now();
        for (auto& v : inputs) sum += call(v);
        elapsed += std::chrono::duration<double, std::nano>(std::chrono::steady_clock::now() - start).count();
        if (sum != expected * batch) std::abort();
        for (auto& v : inputs) if (v.size() != size || v.capacity() < minimum) std::abort();
    }
    std::printf("%.3f ", elapsed / (rounds * batch));
}

int main(int argc, char** argv) {
    int64_t n = argc > 1 ? std::atoi(argv[1]) : 1;
    constexpr char data[] = "managed text longer than a short string slot";
    scpp::string s{data};
#ifdef INTEGER
    sample(fn_b0, n, 32, 32, n + 10, 32, 32);
    sample(fn_b1, n, 32, 32, n * 2 + 1, 32, 32);
    sample(fn_b2, n, 32, 32, n + 10, 32, 32);
    sample(fn_b3, n, 32, 32, n + 10, 32, 32);
    sample(fn_b4, n, 32, 32, n * 2, 32, 32);
    sample(fn_b5, n, 32, 64, n + 10, 33, 64);
    sample(fn_b6, n, 32, 32, n + 10, 33, 32);
    sample(fn_b7, n, 32, 32, n + 10, 32, 32);
    sample(fn_b8, n, 32, 32, (n + 2) * 3 / 2 % 11, 32, 32);
#elif defined(LOCALS)
    for (auto call : {fn_b0, fn_b1, fn_b2}) sample(call, n, 32, 32, n, 32, 32);
    sample(fn_b3, n, 32, 32, 33, 33, 32);
    sample(fn_b4, n, 32, 32, n, 1, 32);
    for (auto call : {fn_b5, fn_b6, fn_b7}) sample(call, s, 32, 32, sizeof(data) - 1, 32, 32);
    sample(fn_b8, s, 32, 32, sizeof(data) - 1, 1, 32);
#elif defined(COMPOSE)
    sample(fn_b0, n, 32, 32, n + 1, 32, 32);
    sample(fn_b1, n, 32, 32, n, 32, 32);
    sample(fn_b2, n, 32, 64, 33, 33, 64);
    sample(fn_b3, n, 32, 32, 33, 33, 32);
    sample(fn_b4, n, 32, 64, 23, 34, 64);
    sample(fn_b5, s, 32, 32, sizeof(data) - 1, 32, 32);
    sample(fn_b6, s, 32, 64, 33, 33, 64);
    sample(fn_b7, s, 32, 32, 33, 33, 32);
    sample(fn_b8, s, 32, 64, 3, 34, 64);
#elif defined(TRANSFER)
    sample(fn_b0, n, 32, 32, n + 1, 32, 32);
    sample(fn_b1, n, 32, 32, n, 32, 32);
    for (auto call : {fn_b2, fn_b3, fn_b4}) sample(call, n, 32, 32, 31, 31, 32);
    sample(fn_b5, s, 32, 32, sizeof(data) - 1, 32, 32);
    for (auto call : {fn_b6, fn_b7, fn_b8}) sample(call, s, 32, 32, 31, 31, 32);
#else
    sample(fn_b0, n, 32, 32, 32, 32, 128);
    sample(fn_b1, n, 32, 64, 32, 32, 64);
    sample(fn_b2, n, 32, 32, 0, 0, 32);
    sample(fn_b3, n, 32, 32, n, 128, 128);
    sample(fn_b4, n, 32, 128, n, 128, 128);
    sample(fn_b5, s, 32, 32, 0, 0, 32);
    sample(fn_b6, s, 4, 4, sizeof(data) - 1, 32, 32);
    sample(fn_b7, s, 32, 32, 2, 2, 32);
    sample(fn_b8, s, 32, 32, 32, 32, 64);
#endif
    std::puts("");
}
