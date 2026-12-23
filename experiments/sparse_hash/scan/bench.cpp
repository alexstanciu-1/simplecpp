#include "entry.hpp"
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
using namespace scpp::sdk_detail;
using I=scpp::int64;
using S=scpp::string;
using N=scpp_ir::buffer_owner<I>;
#include "values.hpp"
#include "scan.inc"
extern "C" int64_t g_key_equal_word(const void*,const void*) noexcept;
I parity(const void* a,const void* b){
    return (*static_cast<const I*>(a)&1)==(*static_cast<const I*>(b)&1);
}
template<class T> void scan(const char* type,scpp_generic::equal_fn eq,I n,I reps){
    scpp_ir::buffer_owner<T> items;
    scpp_ir::buffer_grow(items.layout,items,n);
    auto ctx=context<T>(eq);
    auto find=[&](I id){
        auto key=make<T>(id);
        I out=-1;
        SCAN_CALL(&ctx,&key,&items,&out);
        return out;
    };
    if(find(2)!=0)std::abort();
    for(I i=0;i<n;++i){
        auto key=make<T>(i);
        scpp_ir::buffer_append(items.layout,items,&key);
    }
    if(find(0)!=1 || find(n-1)!=n || find(n)!=0)std::abort();
    I total=0;
    auto needle=make<T>(n-1);
    auto begin=std::chrono::steady_clock::now();
    for(I i=0;i<reps;++i){
        I out=-1;
        SCAN_CALL(&ctx,&needle,&items,&out);
        total+=out;
    }
    auto end=std::chrono::steady_clock::now();
    if(total!=n*reps)std::abort();
    printf("%s,%.5f,%ld\n",type,std::chrono::duration<double,std::nano>(end-begin).count()/total,long(total));
    if constexpr(std::is_same_v<T,I>){
        auto fallback=context<T>(parity);
        I out=-1,key=n+1;
        SCAN_CALL(&fallback,&key,&items,&out);
        if(out!=2)std::abort();
    }
}
int main(int argc,char**argv){
    I scale=argc>1?atoi(argv[1]):1;
    scan<I>("word",g_key_equal_word,256,scale*32);
    scan<I>("callback",map_equal<I>,256,scale*32);
    scan<S>("string",map_equal<S>,32,scale*4);
}
