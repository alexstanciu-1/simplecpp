#include "hand.hpp"
#include <chrono>
#include <random>
#include <vector>
#include <numeric>
#include <algorithm>
#include <cstdio>
#include <cstdlib>
#include <string>
#ifdef SWISS
#include "absl/container/flat_hash_map.h"
#endif
using namespace scpp::sdk_detail;
using I=scpp::int64;
using S=scpp::string;
using N=scpp_ir::buffer_owner<I>;
#define NI __attribute__((noinline))
#include "calls.inc"
#include "values.hpp"
#ifdef SWISS
template<class K>struct Hash{size_t operator()(const K& k)const noexcept{return map_hash<K>(&k);}};
template<class K,class V>struct Table{
    absl::flat_hash_map<K,V,Hash<K>> data;
    NI I position(const K& k){return data.contains(k);}
    NI void reserve(I n){data.reserve(n);}
    NI void put(const K& k,const V& v){data.insert_or_assign(k,v);}
    NI void replace(const K& k,const V& v){data.at(k)=v;}
    NI I remove(const K& k){return data.erase(k);}
    const V& get(const K& k){return data.at(k);}
    size_t size(){return data.size();}
    template<class F> void visit(F f){for(const auto& [k,v]:data)f(k,v);}
};
#else
template<class K,class V>struct Table:Auth<K,V>{
    using Auth<K,V>::slots,Auth<K,V>::row,Auth<K,V>::plan;
    size_t size(){return slots.live;}
#if defined(HAND) || defined(TYPED)
    inline static const comparison::Context policy{&row.layout.range,key_policy<K>::hash,key_policy<K>::equal};
    auto alg(){
#ifdef HAND
        return comparison::Erased{policy,slots,plan};
#else
        return comparison::Algorithm<K,V>{policy,slots,plan};
#endif
    }
    NI I position(const K& k){return alg().position(&k);}
    NI void reserve(I n){alg().reserve(n);}
    NI void put(const K& k,const V& v){alg().put(&k,&v);}
    NI void replace(const K& k,const V& v){
#ifdef HAND
        alg().replace(&k,&v);
#else
        alg().write(alg().position(&k),&v);
#endif
    }
    NI I remove(const K& k){return alg().remove(&k);}
#endif
#if !defined(HAND) && !defined(TYPED)
    V get(const K& k){return this->at(k);}
    template<class F> void visit(F f){
        for(I i=0;(i=this->next_live(i))!=0;){
            auto k=this->key_at(i-1);
            auto v=this->value_at(i-1);
            f(k,v);
        }
    }
#else
    const V& get(const K& k){
        auto* p=sparse::checked(slots,row.layout.range,this->position(k)-1);
        return *reinterpret_cast<const V*>(p+row.fields[1].offset);
    }
    template<class F> void visit(F f){
        for(unsigned i=0;i<slots.limit;++i)if(slots.ctrl[i]<128){
            auto* p=slots.data+i*row.layout.range.width;
            f(*reinterpret_cast<K*>(p),*reinterpret_cast<V*>(p+row.fields[1].offset));
        }
    }
#endif
};
#endif
uint64_t score(const S& x){return x.size()*31+static_cast<unsigned char>(x.data()[x.size()-1]);}
uint64_t score(I x){return x;}
uint64_t score(const N& x){return x.live*31+x.at(0);}
template<class K,class V>void run(const char* type,I n){
    std::vector<K> keys; std::vector<V> vals;std::vector<I> ids(n);
    std::iota(ids.begin(),ids.end(),0);std::mt19937 gen(6731);std::shuffle(ids.begin(),ids.end(),gen);
    for(I i=0;i<2*n;++i){keys.push_back(make<K>(100003+17*i));vals.push_back(make<V>(103+13*i));}
    for(std::string op:{"insert","grow","hit","miss","replace","walk","churn"}){
        Table<K,V> t;
        if(op!="grow")t.reserve(n);
        if(op!="grow" && op!="insert")for(I i=0;i<n;++i)t.put(keys[i],vals[i]);
        int reps=op=="hit"||op=="miss"||op=="walk"?32:1;
        uint64_t sum=0;
        auto start=std::chrono::steady_clock::now();
        for(int r=0;r<reps;++r){
            if(op=="insert" || op=="grow")for(I i=0;i<n;++i)t.put(keys[i],vals[i]);
            else if(op=="hit")for(auto i:ids)sum+=bool(t.position(keys[i]));
            else if(op=="miss")for(auto i:ids)sum+=bool(t.position(keys[n+i]));
            else if(op=="replace")for(auto i:ids)t.replace(keys[i],vals[n+i]);
            else if(op=="walk")t.visit([&](auto& k,auto& v){sum+=score(k)*7+score(v);});
            else for(auto i:ids){sum+=t.remove(keys[i]);t.put(keys[i],vals[n+i]);}
        }
        auto end=std::chrono::steady_clock::now();
        if(t.size()!=size_t(n))std::abort();
        uint64_t check=0;
        for(I i=0;i<n;++i){
            auto& v=vals[i+((op=="replace"||op=="churn")?n:0)];
            if(!same(t.get(keys[i]),v)||t.position(keys[i+n]))std::abort();
            check+=score(keys[i])*7+score(v);
        }
        if((op=="hit"&&sum!=uint64_t(n*reps))||(op=="miss"&&sum)||(op=="walk"&&sum!=check*reps)||(op=="churn"&&sum!=uint64_t(n)))std::abort();
        printf("%s,%ld,%s,%.4f,%lu\n",type,long(n),op.c_str(),std::chrono::duration<double,std::nano>(end-start).count()/(n*reps),static_cast<unsigned long>(check+sum));
    }
}
#ifdef SPARSE_CANDIDATES
#include "candidate.inc"
#else
int main(int argc,char**argv){
    I n=argc>1?atoi(argv[1]):128;
    run<I,I>("ii",n);run<S,I>("si",n);run<I,S>("is",n);run<I,N>("iv",n);run<S,N>("sv",n);
}
#endif
