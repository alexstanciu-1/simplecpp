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
#ifdef SPARSE_REORDERED
constexpr size_t key_index=1,value_index=0;
#else
constexpr size_t key_index=0,value_index=1;
#endif
template<class K,class V>void verify(){
    Auth<K,V> table;
    std::map<I,I> expected;
    std::mt19937 rng(154);
    auto check=[&](I id){
        auto key=make<K>(id);
        auto pos=table.position(key);
        assert(bool(pos)==expected.contains(id));
        if(pos){
            assert(same(table.at(key), make<V>(expected.at(id))));
            auto& row=table.row;
            auto p=sparse::checked(table.slots,row.layout.range,pos-1);
            assert(same(*reinterpret_cast<K*>(p+row.fields[key_index].offset),key));
            assert(same(*reinterpret_cast<V*>(p+row.fields[value_index].offset),make<V>(expected.at(id))));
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
    size_t visited=0;
    for(I i=0; (i=table.next_live(i))!=0;) {
        auto key=table.key_at(i-1);
        assert(table.position(key)==i && same(table.value_at(i-1),table.at(key)));
        ++visited;
    }
    assert(visited==table.slots.live);
    for(unsigned i=0;i<=table.slots.limit;++i)
        assert(uint64_t(table.masks(i,0))==sparse::masks(table.slots.ctrl,table.slots.limit,i,0));
    {
        auto copy=table.slots;
        assert(copy.data!=table.slots.data && copy.live==table.slots.live);
        auto moved=std::move(copy);
        assert(!copy.data && moved.live==table.slots.live);
    }
    auto limit=table.slots.limit;
    table.clear();assert(!table.slots.live && table.slots.limit==limit && !table.next_live(0));
    try { table.value_at(0); std::abort(); } catch (...) {}
    try { table.at(make<K>(0)); std::abort(); } catch (...) {}
    table.put(make<K>(1),make<V>(2));expected[1]=2;check(1);
    auto saved=table.at(make<K>(1));
    table.reset();
    assert(!table.slots.data && !table.slots.ctrl && !table.slots.limit && !table.plan.data && !table.next_live(0));
    assert(same(saved,make<V>(2)));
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
        assert(*reinterpret_cast<I*>(p+t.row.fields[value_index].offset)==i+1);
    }
    assert(!t.position({181}) && t.slots.live==180);
    puts("PASS constant hash and tag across sentinel, collisions, tombstones and growth");
}
#ifdef SPARSE_CANDIDATES

void invalid_candidates(){
    Auth<I,I> t;
    I key=77;
    auto expect_failure=[&](I index){
        try {
#ifdef SPARSE_CHECK_SLOT
            t.candidate(index,key);
#else
            t.key_at(index);
#endif
        } catch(...) {return;}
        std::abort();
    };
    expect_failure(0);
    t.reserve(26);
    t.put(key,42);
    auto slot=t.position(key)-1;
    assert(slot>=0);
#ifdef SPARSE_CHECK_SLOT
    assert(t.candidate(slot,key) && !t.candidate(slot,key+1));
#endif
    expect_failure(-1);
    expect_failure(INT64_MAX);
    expect_failure(t.slots.limit);
    expect_failure(t.slots.limit+1);
    expect_failure((slot+1)%t.slots.limit);
    t.remove(key);
    expect_failure(slot);
    puts("PASS empty, invalid, sentinel, cloned, vacant and retired candidates");
}
#endif
int main(){
#ifdef SPARSE_CANDIDATES
    invalid_candidates();
#endif
    collisions();
    verify<I,I>();verify<S,I>();verify<I,S>();verify<I,N>();verify<S,N>();
    puts("PASS 40000 randomized operations across five composed layouts");
}
