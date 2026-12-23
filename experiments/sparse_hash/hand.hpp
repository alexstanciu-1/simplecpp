#pragma once
#include "entry.hpp"
// Same 16-lane probing, sentinel, tombstones, load threshold and relocation plan.
// The erased instantiation lives in a separate translation unit without LTO.
namespace comparison {
using I=int64_t;
using namespace sparse;
struct Context {
    const Layout* row;
    scpp_generic::hash_fn hash;
    scpp_generic::equal_fn equal;
};
template<class K=void,class V=void> struct Algorithm {
    const Context& policy;
    Header& b;
    buffer_header& plan;
    I hash(const void* key) const {
        if constexpr(std::is_void_v<K>)return policy.hash(key);
        else return scpp::sdk_detail::map_hash<K>(key);
    }
    bool same(const void* x,const void* y) const {
        if constexpr(std::is_void_v<K>)return policy.equal(x,y);
        else return *static_cast<const K*>(x)==*static_cast<const K*>(y);
    }
    I probe(const void* key,uint64_t h) const {
        uint64_t n=b.limit;
        if(!n)return 0;
        uint64_t start=(h>>7)&n;
        I first=0;
        for(uint64_t step=0;step<=n;){
            auto m=masks(b.ctrl,n,start,h&127);
            for(unsigned hits=m&65535;hits;hits&=hits-1){
                auto i=(start+std::countr_zero(hits))&n;
                if(same(checked(b,*policy.row,i),key))return I(i+1);
            }
            unsigned emptyBits=(m>>16)&65535,avail=emptyBits|((m>>32)&65535);
            if(!first && avail)first=-1-I((start+std::countr_zero(avail))&n);
            if(emptyBits)return first;
            step+=16;start=(start+step)&n;
        }
        return first;
    }
    void reserve(uint64_t count){
        if(count>2147483647)buffer_failure(3);
        if(b.limit && count*8<=(uint64_t(b.limit)+1)*7)return;
        uint64_t n=15;
        while(count*8>(n+1)*7)n=n*2+1;
        const auto& l=buffer_owner<I>::layout;
        buffer_shrink(l,plan,0);
        buffer_grow(l,plan,n); I zero=0;
        buffer_construct_repeated(l,plan,n,&zero);
        auto* slots=reinterpret_cast<I*>(plan.data);
        for(uint64_t i=0;i<b.limit;++i){
            if(control(b,i)>=empty)continue;
            uint64_t h=hash(checked(b,*policy.row,i));
            uint64_t start=(h>>7)&n;
            bool found=false;
            for(uint64_t step=0;step<=n && !found;){
                for(unsigned j=0;j<16;++j){
                    auto pos=(start+j)&n;
                    if(pos!=n && !slots[pos]){
                        slots[pos]=(i+1)*128+(h&127);found=true;break;
                    }
                }
                step+=16;start=(start+step)&n;
            }
        }
        relocate(b,*policy.row,plan);buffer_drop(l,plan);
    }
    I position(const void* k){
#ifdef SPARSE_SHARED_POSITION
        return std::max<I>(0,probe(k,hash(k)));
#else
        uint64_t h=hash(k), n=b.limit;
        if(!n)return 0;
        uint64_t start=(h>>7)&n;
        for(uint64_t step=0;step<=n;){
            auto m=masks(b.ctrl,n,start,h&127);
            for(unsigned hits=m&65535;hits;hits&=hits-1){
                auto i=(start+std::countr_zero(hits))&n;
                if(same(checked(b,*policy.row,i),k))return I(i+1);
            }
            if((m>>16)&65535)return 0;
            step+=16;start=(start+step)&n;
        }
        return 0;
#endif
    }
    I remove(const void* k){auto p=position(k);if(p)erase(b,*policy.row,p-1);return p!=0;}
    void write(I p,const void* v){
        auto& f=buffer_record_layout::of(policy.row).fields[1];
        sparse::replace(checked(b,*policy.row,p-1)+f.offset,*f.child,v);
    }
    void put(const void* k,const void* v){
        auto h=hash(k);I p=probe(k,h);
        if(p>0){write(p,v);return;}
        uint64_t count=uint64_t(b.live)+1;
        if(!p || count*8>(uint64_t(b.limit)+1)*7){reserve(count);p=probe(k,h);}
        const void* fields[]={k,v};
        construct_fields(b,*policy.row,-1-p,h&127,fields,2);
    }
};
struct Erased {
    const Context& c;Header& b;buffer_header& plan;
    I position(const void*);I remove(const void*);
    void put(const void*,const void*);void reserve(I);void replace(const void*,const void*);
};
}
