// Isolate copy distance from element checks and allocation. Keep all ranges disjoint.
#include <chrono>
#include <cstdio>
#include <cstring>
#include <cstdint>
#include <algorithm>
#include <array>
#include <new>
int main() {
    using namespace std::chrono;
    for (size_t n : {4096,4097,16385}) {
        auto src = new unsigned char[n];
        auto dst = new unsigned char[n];
        asm volatile("" : : "r"(dst), "r"(src) : "memory");
        std::printf("allocation,%zu,%zu\n", n, (uintptr_t(dst)-uintptr_t(src))%4096);
        delete[] dst;
        delete[] src;
        auto block = new unsigned char[2*n + 8192];
        std::memset(block, 17, 2*n + 8192);
        for (size_t offset : {0,16,32,64,128,256,512,1024,2048,4080}) {
            auto out = block + ((n+4095)/4096)*4096 + offset;
            std::array<double, 9> ns;
            for (double& t : ns) {
                auto start = steady_clock::now();
                for (int i=0; i<4096; ++i) {
                    std::memmove(out,block,n);
                    asm volatile("" : : "r"(out) : "memory");
                }
                t = duration<double,std::nano>(steady_clock::now()-start).count()/4096;
            }
            std::sort(ns.begin(), ns.end());
            std::printf("distance,%zu,%zu,%.2f\n", n, offset, ns[4]);
        }
        delete[] block;
    }
}
