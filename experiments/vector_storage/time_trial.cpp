#include <chrono>
#include <cstdio>

namespace App { int scpp_entry_body(); }

int main() {
    constexpr int repetitions = 5000;
    auto start = std::chrono::steady_clock::now();
    int checksum = 0;
    for (int i = 0; i < repetitions; ++i) checksum += App::scpp_entry_body();
    if (checksum != 2 * repetitions) return 1;
    auto elapsed = std::chrono::steady_clock::now() - start;
    std::printf("%.4f\n", std::chrono::duration<double, std::nano>(elapsed).count() / (2048 * repetitions));
}
