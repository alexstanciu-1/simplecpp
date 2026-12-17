#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <cstdint>
using I = std::int64_t;
#define CASES(X) X(nullable) X(success) X(fallback) X(sentinel) X(nested) X(inline_box) X(strong) X(implicit_box) X(observe) X(expire) X(exclusive) X(consume) X(text_len) X(errors) X(shared_result) X(optional_record)
#ifdef OUT_CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
#define DECL(n) I fn_##n(I);
CASES(DECL)
}
#ifdef OUT_CPP
using namespace scpp_scalar;
#endif
#define FN(n) fn_##n,
#define NAME(n) #n,
static I (*ops[])(I) = {CASES(FN)};
static const char* names[] = {CASES(NAME)};
static I expected(int k,I x) {
    switch(k) {
        case 0: case 2: case 4: case 13: case 15: return x<0 ? 7 : x;
        case 3: return x<=0 ? 7 : x;
        case 9: return 7;
        case 12: return x<0 ? 7 : sizeof("a moderately long string for testing owned carrier lifetime")-1;
        default: return x;
    }
}
// The same opaque call per sample element, even when the kernel reduces to identity.
int main(int argc,char** argv) {
    if (argc!=2) return 1;
    const auto rounds=std::atoll(argv[1]);
    if (rounds<1 || rounds>100000) return 1;
    I inputs[1024];
    unsigned state=42;
    for (auto& x:inputs) {
        state=1664525u*state+1013904223u;
        x = static_cast<I>(state>>24)-64;
        if ((state&7)==0) x=0;
    }
    for (int k=0;k<16;++k) {
        auto op=ops[k];
        I sum=0,check=0;
        for (I x:inputs) {
            I v=op(x);
            if (v!=expected(k,x)) { std::fprintf(stderr,"%s %ld got %ld expected %ld\n",names[k],x,v,expected(k,x)); return 2; }
            check+=v;
        }
        auto start=std::chrono::steady_clock::now();
        for (int i=0;i<rounds;++i) for(I x:inputs) sum+=op(x);
        auto ns=std::chrono::duration<double,std::nano>(std::chrono::steady_clock::now()-start).count();
        if(sum!=rounds*check) return 3;
        std::printf("%s,%.6f\n",names[k],ns/(rounds*1024));
    }
}
