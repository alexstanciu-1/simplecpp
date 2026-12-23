#include "entry.hpp"
#include <cassert>
#include <cstdio>
using namespace sparse;
using I=int64_t;
struct alignas(64) Managed { I id; };
static int budget=-1,live=0,retired=0;
static Layout child{64,64,[](const Layout*,byte*d,const byte*s,size_t n){
    if (!budget) throw 3;
    if (budget>0)--budget;
    std::memcpy(d,s,64*n);live+=n;
},[](const Layout*,byte*d,byte*s,size_t n)noexcept{std::memcpy(d,s,64*n);live+=n;},
[](const Layout*,byte*,size_t n)noexcept{live-=n;retired+=n;},nullptr,
[](const Layout*,byte*,size_t n,bool)noexcept{live-=n;}};
int main(){
    const auto& word=buffer_owner<I>::layout;
    Record<2> plain({&word,&word}), mixed({&word,&child});
#ifndef SPARSE_LEGACY_PRODUCT
    assert(!plain.layout.range.move && !plain.layout.range.destroy && !plain.layout.range.release);
#endif
    assert(mixed.layout.range.move && mixed.layout.range.destroy && mixed.layout.range.release);
    Record<2> row({&child,&child});
    auto& l=row.layout.range;
    assert(l.alignment==64 && l.width==128);
    Header b;
    allocate(b,l,31);
    Managed a{11},v{101};
    const void* args[]={&a,&v};
    budget=1;
    try{construct_fields(b,l,2,0,args,2);return 1;}catch(int){}
    assert(!b.live && live==0 && retired==0 && b.ctrl[2]==empty);
    budget=-1;
    for(auto i:{0,10,30})construct_fields(b,l,i,i,args,2);
    I words[63]={};
    buffer_header plan{reinterpret_cast<byte*>(words),63,63};
    words[1]=128;words[14]=11*128+10;
    for(I bad:{0,128,256,-1,127}){
        words[62]=bad;
        try{relocate(b,l,plan);return 2;}catch(...){}
        assert(b.live==3 && b.limit==31 && retired==0 && live==6);
    }
    words[62]=31*128+30;
    relocate(b,l,plan);
    assert(b.limit==63 && b.live==3 && retired==0 && live==6);
    for(auto i:{1,14,62}){
        auto* p=checked(b,l,i);
        assert(reinterpret_cast<Managed*>(p)->id==11 && reinterpret_cast<Managed*>(p+64)->id==101);
    }
    I next[129]={};
    buffer_header larger{reinterpret_cast<byte*>(next),129,129};
    next[63]=2*128+1;next[64]=15*128+14;next[128]=next[63];
    try{relocate(b,l,larger);return 3;}catch(...){}
    assert(b.limit==63 && b.live==3 && live==6 && !retired);
    next[128]=63*128+62;
    relocate(b,l,larger);
    assert(b.limit==129 && b.live==3 && live==6 && !retired);
    assert(control(b,63)==1 && control(b,64)==14 && control(b,128)==62);
    reset(b,l);assert(live==0 && retired==6);
    puts("PASS composed aligned entry, partial acquisition, invalid plans, relocation and retirement");
}
