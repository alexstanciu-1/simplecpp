// Dev002 diagnostic. Each pair is disjoint, including for reverse copies.
#include <algorithm>
#include <array>
#include <chrono>
#include <cstdio>
#include <cstring>
#include <cstdint>
#include <new>
#include <utility>
using byte = unsigned char;
using namespace std::chrono;
static void blocks(byte* dst, const byte* src, size_t n) {
    while (n >= 64) {
        std::memcpy(dst, src, 64);
        dst += 64;
        src += 64;
        n -= 64;
    }
    std::memcpy(dst, src, n);
}
int main() {
    puts("bytes,owners,source_mod64,delta,move_ns,copy_ns,block_ns");
    for (size_t n : {64,511,1024,2048,4095,4096,4097,8193,16385,65536}) {
        auto pitch = (n+4095)/4096*4096;
        for (size_t owners : {1,16}) {
            auto step = 2*pitch+8192;
            auto p = static_cast<byte*>(::operator new(owners*step,std::align_val_t(64)));
            std::memset(p, 17, owners*step);
            for (size_t shift : {0,16,32,48}) for (size_t offset : {0,8,16,24,32,48,64,256,2048,4080}) for (bool reverse : {false,true}) {
                auto src = p + shift, dst = src+pitch+offset;
                if (reverse) std::swap(src,dst);
                std::printf("%zu,%zu,%zu,%td",n,owners,uintptr_t(src)%64,dst-src);
                for (auto op : {+[](byte*d,const byte*s,size_t m){std::memmove(d,s,m);},
                                +[](byte*d,const byte*s,size_t m){std::memcpy(d,s,m);},blocks}) {
                    std::array<double,7> samples;
                    int reps = 64 + 1048576/n;
                    for (auto& sample : samples) {
                        auto t = steady_clock::now();
                        for (int i=0; i<reps; ++i) {
                            auto k = (i & (owners-1))*step;
                            op(dst+k,src+k,n);
                        }
                        sample = duration<double,std::nano>(steady_clock::now()-t).count()/reps;
                    }
                    std::sort(samples.begin(),samples.end());
                    std::printf(",%.2f",samples[3]);
                }
                std::puts("");
            }
            ::operator delete(p,std::align_val_t(64));
        }
    }
}
