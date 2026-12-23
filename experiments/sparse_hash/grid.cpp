#include "entry.hpp"
#include <cassert>
#include <cstdio>
#include <string>
#include <random>
#include <map>
using namespace scpp::sdk_detail;
using I=scpp::int64;
using S=scpp::string;
using N=scpp_ir::buffer_owner<I>;
#define NI __attribute__((noinline))
#include "calls.inc"
#include "values.hpp"
template<class K,class V>void verify(){
    Auth<K,V> table;
    std::map<I,I> expected;
    std::mt19937 rng(154);
    auto check=[&](I id){
        auto key=make<K>(id);
        auto pos=table.position(key);
        assert(bool(pos)==expected.contains(id));
        if(pos){
            auto& row=table.row;
            auto p=sparse::checked(table.slots,row.layout.range,pos-1);
            assert(same(*reinterpret_cast<K*>(p),key));
            assert(same(*reinterpret_cast<V*>(p+row.fields[1].offset),make<V>(expected.at(id))));
        }
    };
    for(int j=0;j<8000;++j){
        I id=rng()%450;
        auto k=make<K>(id);
        if(rng()%3){table.put(k,make<V>(j));expected[id]=j;}
        else assert(table.remove(k)==I(expected.erase(id)));
        if(j==1900)table.reserve(1024);
        if(j%211==0)for(I i=0;i<450;++i)check(i);
        check(id);assert(table.slots.live==expected.size());
    }
    for(unsigned i=0;i<=table.slots.limit;++i)
        assert(uint64_t(table.masks(i,0))==sparse::masks(table.slots.ctrl,table.slots.limit,i,0));
    table.clear();assert(!table.slots.live);
    table.put(make<K>(1),make<V>(2));expected[1]=2;check(1);
}
// Every key starts at the sentinel with the same tag. Exercise full groups,
 // wraparound, deletion before a later hit and replacement without duplication.
struct Collision { I id; };
template<> struct key_policy<Collision> {
    static I hash(const void*) {return 0x7fffffffffffffffLL;}
    static I equal(const void* a,const void* b) {
        return static_cast<const Collision*>(a)->id==static_cast<const Collision*>(b)->id;
    }
};
void collisions(){
    Auth<Collision,I> t;
    for(I i=0;i<180;++i)t.put({i},i);
    for(I i=0;i<100;++i)assert(t.remove({i}));
    for(I i=100;i<180;++i)t.put({i},i+1);
    assert(t.slots.live==80);
    for(I i=0;i<100;++i)t.put({i},i+1);
    t.reserve(1024);
    for(I i=0;i<180;++i){
        auto pos=t.position({i});
        assert(pos>0);
        auto p=sparse::checked(t.slots,t.row.layout.range,pos-1);
        assert(*reinterpret_cast<I*>(p+t.row.fields[1].offset)==i+1);
    }
    assert(!t.position({181}) && t.slots.live==180);
    puts("PASS constant hash and tag across sentinel, collisions, tombstones and growth");
}
int main(){
    collisions();
    verify<I,I>();verify<S,I>();verify<I,S>();verify<I,N>();verify<S,N>();
    puts("PASS 40000 randomized operations across five composed layouts");
}
