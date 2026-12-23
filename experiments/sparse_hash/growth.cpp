#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
#include "entry.hpp"
using namespace scpp::sdk_detail;
using I=scpp::int64;
using S=scpp::string;
using N=scpp_ir::buffer_owner<I>;
#define NI __attribute__((noinline))
#include "calls.inc"
#include "values.hpp"
using Clock=std::chrono::steady_clock;
static Clock::time_point stamp[7];
void sparse_stamp(unsigned i){stamp[i]=Clock::now();}
template<class K,class V>void trial(const char* type,I n){
    Auth<K,V> t;
    t.reserve(n);
    for(I i=0;i<n;++i)t.put(make<K>(100003+17*i),make<V>(103+13*i));
    auto old=t.slots.limit;
    sparse_stamp(0);
    t.reserve(n+1);
    sparse_stamp(6);
    if(t.slots.live!=n || t.slots.limit!=2*old+1)std::abort();
    for(I i=0;i<n;++i){
        auto pos=t.position(make<K>(100003+17*i));
        if(!pos)std::abort();
        auto* p=sparse::checked(t.slots,t.row.layout.range,pos-1);
        if(!same(*reinterpret_cast<const V*>(p+t.row.fields[1].offset),make<V>(103+13*i)))std::abort();
    }
    printf("%s,%ld",type,long(n));
    for(unsigned i=1;i<=7;++i){
        auto d=i==7?stamp[6]-stamp[0]:stamp[i]-stamp[i-1];
        printf(",%.4f",std::chrono::duration<double,std::nano>(d).count()/n);
    }
    puts("");
}
int main(){
    for(I n:{224,3584,14336}){
        trial<I,I>("ii",n);
        trial<S,I>("si",n);
        trial<I,N>("iv",n);
    }
}
