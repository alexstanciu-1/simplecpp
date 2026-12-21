#include <chrono>
#include <set>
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
    for (int size : {0, 4, 8, 22, 23, 128, 4096}) {
        for (int prefix : std::set<int>{0, 7, 127, size-1, size, size+1}) {
            if (prefix < 0 || prefix > size+1) continue;
            std::string bytes(size, 'a');
            const text left{bytes};
            if (prefix < size) bytes[prefix] = char(255);
            if (prefix > size) bytes.push_back(0);
            const text right{bytes};
            const int rounds = 8000000 / (prefix + 8) + 10000;
            int less = 0;
            const auto start = std::chrono::steady_clock::now();
            for (int i = 0; i < rounds; ++i) {
                asm volatile("" : : "r"(&left), "r"(&right) : "memory");
                less += left.compare(right) < 0;
            }
            const auto end = std::chrono::steady_clock::now();
            if (less != (prefix != size ? rounds : 0)) std::abort();
            std::printf("%d/%d %.3f\n", size, prefix, std::chrono::duration<double,std::nano>(end-start).count()/rounds);
        }
    }
}
