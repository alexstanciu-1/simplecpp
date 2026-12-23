#include <chrono>
#include <cstdint>
#include <cstdio>
#include <cstdlib>
using I = std::int64_t;
extern "C" I observe_address(const I* p) noexcept {return *p;}
extern "C" I control_case(I);
extern "C" I pointer_case(I);
int main(int argc,char** argv) {
    if(argc!=3) return 1;
    auto op=std::atoi(argv[1])?pointer_case:control_case;
    I n=std::atoll(argv[2]),sum=0;
    if(n<1 || n>10000000) return 2;
    for(int i=0;i<1024;++i) if(op(i)!=i) return 3;
    auto start=std::chrono::steady_clock::now();
    for(I i=0;i<n;++i) sum+=op(i);
    auto ns=std::chrono::duration<double,std::nano>(std::chrono::steady_clock::now()-start).count();
    if(sum!=n*(n-1)/2) return 4;
    std::printf("%.6f\n",ns/n);
}
