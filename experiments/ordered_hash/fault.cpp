#include "map_io.hpp"
#include <chrono>
#include <vector>
#include <random>
#include <numeric>
#include <cstdio>
#include <string>
#include <cstdlib>
#include <algorithm>
#ifdef SWISS
#include "absl/container/flat_hash_map.h"
#endif
using namespace scpp::sdk_detail;
using I=scpp::int64;using S=scpp::string;
template<class T>using B=scpp_ir::buffer_owner<T>;
using N=B<I>;
template<class T>void grow(B<T>& b,I n){buffer_grow(b.layout,b,n);}
template<class T>void add(B<T>& b,const T& x){buffer_append(b.layout,b,&x);}
template<class T>void writeat(B<T>& b,I i,const T& x){buffer_write(b.layout,b,i,&x);}
template<class T>void del(B<T>& b,I i){buffer_erase(b.layout,b,i);}
template<class K,class V>struct Store{B<K>keys;B<V>values;B<I> hashes,buckets;};
#define NI __attribute__((noinline))
#ifdef SWISS
template<class K>struct H{size_t operator()(const K& k)const noexcept{return map_hash<K>(&k);}};
template<class K,class V>struct Table:Store<K,V>{
using Store<K,V>::keys,Store<K,V>::values;
absl::flat_hash_map<K,I,H<K>> idx;
NI I position(const K& k){auto it=idx.find(k);return it==idx.end()?0:it->second+1;}
NI void reserve(I n){grow(keys,n);grow(values,n);idx.reserve(n);}
NI void put(const K& k,const V& v){
 auto [it,ok]=idx.try_emplace(k,keys.live);
 if(!ok){writeat(values,it->second,v);return;}
 try{
 if(keys.live==keys.limit){I n=keys.live?keys.live*2:4;grow(keys,n);grow(values,n);}
 add(keys,k);add(values,v);
 }catch(...){buffer_truncate(keys.layout,keys,values.live);idx.erase(it);throw;}
}
NI void replace(const K& k,const V& v){writeat(values,idx.at(k),v);}
NI bool remove(const K& k){auto it=idx.find(k);if(it==idx.end())return false;
 I i=it->second;idx.erase(it);del(keys,i);del(values,i);
 for(auto& e:idx)if(e.second>i)--e.second;
 return true;}
};
#else
#include "calls.inc"
template<class K,class V>using Table=Auth<K,V>;
#endif
template<class T>T make(I i){
 if constexpr(std::is_same_v<T,S>){auto t=std::string("ordered-benchmark-long-text-")+std::to_string(i);return S(t.data(),t.size());}
 else if constexpr(std::is_same_v<T,N>){N b;grow(b,8);for(I j=0;j<8;++j)add(b,i+j);return b;}
 else return i;
}
using U=uint64_t;
U score(const S& x){return x.size()*31+static_cast<unsigned char>(x.data()[x.size()-1]);}
U score(I x){return x;}
U score(const N& x){return x.live*31+x.at(0);}
template<class K,class V> NI U walk(const Store<K,V>& t){U s=0;for(I i=0;i<t.keys.live;++i)s=s*31+score(t.keys.at(i))*7+score(t.values.at(i));return s;}
template<class T>bool eq(const T&a,const T&b){if constexpr(std::is_same_v<T,N>){if(a.live!=b.live)return false;for(I j=0;j<a.live;++j)if(a.at(j)!=b.at(j))return false;return true;}else return a==b;}

struct Failed { static inline int live=0; Failed(){++live;} Failed(const Failed&){++live;} ~Failed(){--live;} };
using L=scpp::detail::element_layout;
static int released=0;
static void fail(const L*,unsigned char*,const unsigned char*,size_t){throw Failed{};}
static void drop(const L*,unsigned char* p,size_t n) noexcept {released+=n;B<S>::layout.destroy(&B<S>::layout,p,n);}
#define CHECK(x) if(!(x))std::abort()
void check_failures(){
 Table<S,N> t;
 t.reserve(8);
 S old=make<S>(6),key=make<S>(5);N value=make<N>(87);
 t.put(old,value);
 for(int which:{0,1})for(int i=0;i<100;i++){
   auto ctx=t.meta_put;L k=*ctx.layout1,v=*ctx.layout0;
   k.destroy=drop;
   if(which)v.copy=fail;else k.copy=fail;
   ctx.layout1=&k;ctx.layout0=&v;
   try{t.call_put(&ctx,&key,&value,&t.keys,&t.values,&t.hashes,&t.buckets,nullptr);std::abort();}
   catch(const Failed&){CHECK(Failed::live==1);}
   CHECK(Failed::live==0);
   CHECK(t.keys.live==1 && t.values.live==1 && t.hashes.live==1);
   CHECK(t.position(old)==1 && t.position(key)==0 && eq(t.values.at(0),value));
   CHECK(released==(which?i+1:0));
 }
 t.put(key,value);CHECK(t.position(key)==2);CHECK(eq(t.values.at(1),value));
 Table<I,I> w;w.reserve(1030);
 std::mt19937_64 rng(123);
 for(int i=0;i<1027;i++){
  I x=i==0?INT64_MIN:i==1?INT64_MAX:i==2?0:std::bit_cast<I>(rng());
  w.put(x,x); CHECK(w.hashes.at(i)==map_hash<I>(&x) && w.position(x)==i+1);
 }
 puts("200 injected failures, 100 rollback releases, recovery, 1027 native hash matches");
}

void boundaries(){
 for(I n:{16,24,32,48,64,96,128,192}){
  Table<S,N> t; auto val=make<N>(73),v=make<N>(85);
  for(I i=0;i<n;++i)t.put(make<S>(i),val);
  S k=make<S>(n),prev=make<S>(n/2);
  auto put=t.meta_put;auto replace=t.meta_replace;
  L bad=*put.layout0;bad.copy=fail;put.layout0=&bad;replace.layout0=&bad;
  try{t.call_replace(&replace,&prev,&v,&t.keys,&t.values,&t.hashes,&t.buckets,nullptr);std::abort();}catch(const Failed&){}
  try{t.call_put(&put,&k,&v,&t.keys,&t.values,&t.hashes,&t.buckets,nullptr);std::abort();}catch(const Failed&){}
  CHECK(!Failed::live && t.keys.live==n && t.values.live==n && t.hashes.live==n && !t.position(k));
  for(I i=0;i<n;i++){CHECK(t.position(make<S>(i))==i+1 && eq(t.values.at(i),val));}
  t.put(k,v);t.replace(prev,v);CHECK(t.position(k)==n+1 && eq(t.values.at(n/2),v));
 }
 puts("8 rollback boundaries plus managed replacement and recovery");
}
void randomized(){
 Table<I,I> t;
 std::vector<I> keys,values; std::mt19937_64 rng(12345);
 for(int j=0;j<8000;++j){
  I k=I(rng()%360)-180,x=I(rng()&0xffff);
  auto it=std::find(keys.begin(),keys.end(),k);auto i=it-keys.begin();bool seen=it!=keys.end();
  switch(rng()%5){
   case 0:case 1: CHECK(t.remove(k)==seen);if(seen){keys.erase(it);values.erase(values.begin()+i);}break;
   case 2:if(seen){t.replace(k,x);values[i]=x;}break;
   default:t.put(k,x);if(seen)values[i]=x;else {keys.push_back(k);values.push_back(x);}
  }
  CHECK(t.keys.live==keys.size() && t.values.live==keys.size());
  if(j%13==0)for(size_t z=0;z<keys.size();++z){CHECK(t.position(keys[z])==I(z+1) && t.keys.at(z)==keys[z] && t.values.at(z)==values[z]);}
 }
 puts("8000 randomized operations");
}
void stress(){
 Table<I,I> t;
 std::vector<I> ks;
 // Force two full groups, identical tags, overflow and wraparound.
 for(I j=0;ks.size()<83;++j){
  I h=map_hash<I>(&j);if((h&7)==7 && ((h>>48)&255)==95)ks.push_back(j);
 }
 for(I i=0;i<80;i++)t.put(ks[i],i);
 for(I round=0;round<33;round++){
  auto k=ks[round];if(!t.remove(k)||t.remove(k)||t.position(k))std::abort();
  t.put(k,round);
  for(I j=0;j<80;j++){I pos=t.position(ks[j]);if(!pos||t.values.at(pos-1)!=j||t.keys.at(pos-1)!=ks[j])std::abort();}
  if(t.position(ks[81]))std::abort();
 }
}

// Distinct widths must use the paired policy even though the same method body runs.
template<class K> void narrow_keys() {
    Table<K,I> t;
    for (I i=0;i<120;++i) {
        K k=static_cast<K>(i-60);
        t.put(k,i);
        CHECK(t.hashes.at(i)==key_policy<K>::hash(&k));
    }
    for (I i=0;i<120;++i) {
        K k=static_cast<K>(i-60);
        CHECK(t.position(k)==i+1);
        t.replace(k, -i);
        CHECK(t.values.at(i)==-i);
    }
    for (I i=0;i<120;i+=2) CHECK(t.remove(static_cast<K>(i-60)));
    for (I i=0;i<120;++i) CHECK(t.position(static_cast<K>(i-60))==(i%2 ? i/2+1 : 0));
}
// Same width as the native word, but keys are compared modulo 16.
static void custom_policy() {
    Table<I,I> t;
    t.reserve(8);
    auto put = t.meta_put;
    put.hash1 = [](const void* k) -> I { return *static_cast<const I*>(k) & 15; };
    put.eq1 = [](const void* a, const void* b) -> I {
        return ((*static_cast<const I*>(a) ^ *static_cast<const I*>(b)) & 15) == 0;
    };
    for (I key : {5, 21, 37}) {
        t.call_put(&put, &key, &key, &t.keys, &t.values, &t.hashes, &t.buckets, nullptr);
        CHECK(t.keys.live == 1 && t.keys.at(0) == 5 && t.hashes.at(0) == 5 && t.values.at(0) == key);
    }
    puts("Custom same-width key policy and narrow key projections passed");
}
int main(){
    custom_policy();
    narrow_keys<uint8_t>();
    narrow_keys<int16_t>();
    narrow_keys<int32_t>();
    check_failures();
    boundaries();
    randomized();
    stress();
}
