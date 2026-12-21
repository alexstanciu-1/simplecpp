#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
#ifdef AUTHORED
#include "string.hpp"
using text = sdk::string;
#else
using text = std::string;
#endif

int main() {
    for (int prefix : {0, 7, 127, 4095, 4096}) {
        std::string bytes(4096, 'a');
        const text left{bytes};
        if (prefix < 4096) bytes[prefix] = char(255);
        const text right{bytes};
        const int rounds = 8000000 / (prefix + 8);
        int less = 0;
        const auto start = std::chrono::steady_clock::now();
        for (int i = 0; i < rounds; ++i) {
            asm volatile("" : : "r"(&left), "r"(&right) : "memory");
            less += left.compare(right) < 0;
        }
        const auto end = std::chrono::steady_clock::now();
        if (less != (prefix < 4096 ? rounds : 0)) std::abort();
        std::printf("%d %.3f\n", prefix, std::chrono::duration<double,std::nano>(end-start).count()/rounds);
    }
}
