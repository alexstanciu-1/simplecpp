#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <cstdint>

extern int64_t cycles(int64_t count) asm(CYCLES);

int main(int argc, char** argv) {
    if (argc != 2) return 1;
    const int64_t count = std::atol(argv[1]);
    const auto start = std::chrono::steady_clock::now();
    const auto sum = cycles(count);
    const auto end = std::chrono::steady_clock::now();
    const auto expected = NULLABLE ? 18 + (count - 2) * (count - 1) / 2 : count * (count - 1) / 2;
    if (sum != expected) return 2;
    std::printf("%lld\n", static_cast<long long>(std::chrono::duration_cast<std::chrono::nanoseconds>(end - start).count()));
}
