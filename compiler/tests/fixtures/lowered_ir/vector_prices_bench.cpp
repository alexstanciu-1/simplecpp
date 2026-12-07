#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <scpp/vectors.hpp>

// Call the generated provider in its own object, with the same runtime vector on each path.
extern scpp::int64 sum_prices(const scpp::vector_int64&) asm(SUM_SYMBOL);

int main(int argc, char** argv) {
    if (argc != 2) return 1;
    const scpp::int64 count = std::atol(argv[1]);
    scpp::vector_int64 prices;
    prices.reserve(count);
    for (scpp::int64 i = 0; i < count; ++i) prices.append(i);
    const auto start = std::chrono::steady_clock::now();
    const auto sum = sum_prices(prices);
    const auto end = std::chrono::steady_clock::now();
    if (sum != count * (count - 1) / 2) return 2;
    std::printf("%lld\n", static_cast<long long>(std::chrono::duration_cast<std::chrono::nanoseconds>(end - start).count()));
}
