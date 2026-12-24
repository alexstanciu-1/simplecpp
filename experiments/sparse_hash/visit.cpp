#include "entry.hpp"
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
using namespace scpp::sdk_detail;
using I=scpp::int64;
using S=scpp::string;
using N=scpp_ir::buffer_owner<I>;
#define NI __attribute__((noinline))
#include "calls.inc"
#include "values.hpp"
extern "C" void hand_visit(const VisitContext*,const void*,const void*,const void*,const void*,void*);
template<class K,class V>void run(const char* type,I n){
    Auth<K,V> t;
    auto needle=make<K>(n-1);
    auto target=make<V>(n+17);
    if(t.matches(needle,target)) std::abort();
    t.reserve(n);
    for(I i=0;i<n;++i)t.put(make<K>(i),make<V>(i+18));
    for(int holes=0;holes<=1;++holes){
        if(holes)for(I i=0;i<n;i+=2)t.remove(make<K>(i));
        if(t.matches(needle,target)!=3 || t.matches(make<K>(n+1),target)!=2 ||
            t.matches(needle,make<V>(n+18))!=1)std::abort();
        for(int external=0;external<=2;++external){
            I total=0;
            auto start=std::chrono::steady_clock::now();
            for(int r=0;r<12;++r){
                if(!external) total+=t.matches(needle,target);
                else if(external==2){
                    I out=0;
                    hand_visit(&t.meta_matches,&needle,&target,&t.slots,&t.plan,&out);
                    total+=out;
                }else for(I p=0;(p=t.next_live(p))!=0;){
                    auto k=t.key_at(p-1);auto v=t.value_at(p-1);
                    total+=key_policy<K>::equal(&k,&needle)+2*key_policy<V>::equal(&v,&target);
                }
            }
            auto elapsed=std::chrono::steady_clock::now()-start;
            if(total!=36)std::abort();
            printf("%s,%d,%d,%.4f\n",type,holes,external,std::chrono::duration<double,std::nano>(elapsed).count()/(12*t.slots.live));
        }
    }
    if(t.survives_clear(t.position(needle)-1,target)!=1 || t.slots.live)std::abort();
}
int main(){run<I,I>("ii",4096);run<I,S>("is",4096);run<S,I>("si",4096);run<S,S>("ss",4096);}
