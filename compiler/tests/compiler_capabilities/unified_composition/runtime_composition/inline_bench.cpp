#include <chrono>
#include <cstdio>
#include <cstdint>
#include <cassert>
#include <cstddef>
#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
int64_t fn_small(int64_t);
int64_t fn_terminated(int64_t);
}
#ifdef CPP
using namespace scpp_scalar;
#endif
static size_t allocs;
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t n) {
    ++allocs;
    return __real__Znwm(n);
}
int main() {
    constexpr int sizes[]={-1,0,1,21,22,23,24,256};
    for (int n:sizes) {
        auto fn=n<0 ? fn_small : fn_terminated;
        int rounds=n<100 ? 100000 : 10000;
        auto expected=n<0 ? 255 : n*(n-1)/2;
        for (int i=0;i<5;++i) assert(fn(n)==expected);
        int64_t sum=0;
        auto before=allocs;
        auto start=std::chrono::steady_clock::now();
        for (int i=0;i<rounds;++i) sum+=fn(n);
        auto elapsed=std::chrono::steady_clock::now()-start;
        assert(sum==expected*rounds);
        auto allocations=allocs-before;
        printf("%.4f %.2f ",std::chrono::duration<double,std::nano>(elapsed).count()/rounds,double(allocations)/rounds);
    }
}
