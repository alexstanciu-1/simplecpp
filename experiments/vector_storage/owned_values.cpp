#include <scpp/vectors.hpp>
#include <chrono>
#include <cstdio>
#include <utility>
#include <vector>

#if defined(STD_VECTOR_CONTROL)
using names = std::vector<scpp::string>;
static void append(names& values, const scpp::string& value) { values.push_back(value); }
#else
using names = scpp::vector_string;
static void append(names& values, const scpp::string& value) { values.append(value); }
#endif

int main() {
    constexpr scpp::int64 count = 128;
    constexpr int repetitions = 2000;
    const scpp::string seed("This string is long enough to own a separate payload allocation.");
    const auto start = std::chrono::steady_clock::now();
    for (int repeat = 0; repeat < repetitions; ++repeat) {
        names original;
        for (scpp::int64 i = 0; i < count; ++i) append(original, seed);
        auto copy = original;
        names moved = std::move(copy);
        original.clear();
        if (moved.size() != count || moved.at(count - 1) != seed) return 1;
    }
    const auto elapsed = std::chrono::steady_clock::now() - start;
    std::printf("%.4f\n", std::chrono::duration<double, std::nano>(elapsed).count() / (count * repetitions));
}
