#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
#include <chrono>
#include <cassert>
#include <cstdio>
using B = scpp_ir::inline_owner<uint64_t,23,24,uint8_t>;
#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
void fn_fill(B&,int64_t);
void fn_deliver_owner(B&,B&);
void fn_transfer(B&,const B&,int64_t);
void fn_combined(B&,const B&,int64_t);
void fn_shift(B&,int64_t);
int64_t fn_scan(const B&);
int64_t fn_terminated(int64_t);
int64_t fn_small(int64_t);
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
template<class F> void measure(int rounds,F fn,int64_t expected,int per_call) {
    int64_t total=0;
    auto before=allocs;
    auto start=std::chrono::steady_clock::now();
    for(int i=0;i<rounds;++i) total+=fn();
    auto elapsed=std::chrono::steady_clock::now()-start;
    assert(total==expected*rounds && allocs-before==size_t(per_call*rounds));
    printf("%.4f ",std::chrono::duration<double,std::nano>(elapsed).count()/rounds);
}
void check(const B& b,int n,int offset=0) {
    auto h=b.ref().view();
    assert(h.live==size_t(n+offset));
    for(int i=0;i<n;++i) assert(h.data[i+offset]==uint8_t(i));
}
int main() {
    measure(100000,[]{return fn_small(511);},255,0);
    for(int n:{0,1,21,22,23,24,256,4096}) {
        int rounds=2000000/(n+40);
        B src,dst;
        fn_fill(src,n);
        check(src,n);
        int64_t sum=0;
        for(int i=0;i<n;++i) sum+=uint8_t(i);
        measure(rounds,[&]{fn_fill(dst,n);return 0;},0,FILL_ALLOCS*(n>23));
        check(dst,n);
        measure(rounds,[&]{return fn_scan(src);},sum,0);
        measure(rounds,[&]{return fn_terminated(n);},sum,n>=23);
        dst.ref().truncate(0);
        measure(rounds,[&]{fn_transfer(dst,src,n);return 0;},0,0);
        check(dst,n);
        measure(rounds,[&]{B b;fn_combined(b,src,n);return 0;},0,n>23);
        B fresh;
        fn_combined(fresh,src,n);
        check(fresh,n);
        dst.ref().grow(n+1);
        uint8_t zero=0;
        dst.ref().append(&zero);
        fn_shift(dst,n);
        check(dst,n,1);
        measure(rounds,[&]{fn_shift(dst,n);return 0;},0,0);
        // The driver supplies an isolated by-value slot. Two transfers restore the input.
        B other;
        auto original=src.ref().view().data;
        measure(rounds,[&]{fn_deliver_owner(other,src);fn_deliver_owner(src,other);return 0;},
                0,2*(FILL_ALLOCS-1)*(n>23));
        check(src,n);
        if (FILL_ALLOCS==1) {
            assert(other.ref().view().live==0);
            assert(src.ref().view().data==original);
        }
    }
}
