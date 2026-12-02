#include "vector_storage.hpp"

#include <chrono>
#include <cstdio>
#include <cstdint>
#include <vector>

using word = std::uint64_t;
using namespace scpp::experiment;
constexpr element_layout words{sizeof(word), alignof(word), nullptr, nullptr, nullptr, nullptr};

#ifdef USE_STORAGE
using buffer = vector_storage;
buffer empty() { return buffer(words); }
void append(buffer& b, word x) { b.append_trivial(&x, sizeof(x)); }
word get(const buffer& b, std::size_t i) { return *reinterpret_cast<const word*>(b.slot(i, sizeof(word))); }
#else
using buffer = std::vector<word>;
buffer empty() { return {}; }
void append(buffer& b, word x) { b.push_back(x); }
word get(const buffer& b, std::size_t i) { return b.at(i); }
#endif

constexpr std::size_t count = 4096;
[[gnu::noinline]] word scan(const buffer& b) {
    word sum = 0;
    for (std::size_t i = 0; i < b.size(); ++i) sum += get(b, i);
    return sum;
}

int main() {
    auto seed = empty();
    for (word i = 0; i < count; ++i) append(seed, i);
    for (int mode = 0; mode < 4; ++mode) {
        const auto start = std::chrono::steady_clock::now();
        word sum = 0;
        for (int rep = 0; rep < 1500; ++rep) {
            // Prevent the compiler from hoisting repeated reads of the fixture.
            asm volatile("" : : "r"(&seed) : "memory");
            if (mode == 0) sum += scan(seed);
            else if (mode == 3) {
                buffer copy(seed);
                sum += scan(copy);
            } else {
                auto rows = empty();
                if (mode == 1) rows.reserve(count);
                for (word i = 0; i < count; ++i) append(rows, i);
                sum += scan(rows);
            }
        }
        if (sum != word{1500} * count * (count - 1) / 2) return 1;
        double ns = std::chrono::duration<double, std::nano>(std::chrono::steady_clock::now() - start).count();
        std::printf("%.3f ", ns / (1500 * count));
    }
    std::puts("");
}
