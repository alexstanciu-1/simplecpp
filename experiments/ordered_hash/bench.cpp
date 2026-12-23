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
template<class K,class V>void run(const char* type,I n){
 std::vector<K> k;std::vector<V> v;std::vector<I> ids(n);std::iota(ids.begin(),ids.end(),0);std::mt19937 gen(6731);std::shuffle(ids.begin(),ids.end(),gen);
 for(I i=0;i<n*2;++i){k.push_back(make<K>(100003+17*i));v.push_back(make<V>(103+13*i));}
 auto check=[&](Table<K,V>& t,const std::vector<I>& order,I offset){
 if(t.keys.live!=n||t.values.live!=n)std::abort();
 for(I j=0;j<n;++j){I i=order[j];if(!eq(t.keys.at(j),k[i])||!eq(t.values.at(j),v[i+offset])||t.position(k[i])!=j+1||t.position(k[i+n])!=0)std::abort();}};
 for(auto op:{"insert","grow","boundary","hit","miss","replace","walk","churn","threshold"}){
 std::string name(op);Table<K,V> t;bool fill=name=="insert"||name=="grow";
 if(name=="threshold"){
  I m=n*3/4;t.reserve(m);for(I i=0;i<m;i++)t.put(k[i],v[i]);
  auto start=std::chrono::steady_clock::now();t.put(k[m],v[m]);auto end=std::chrono::steady_clock::now();
  if(t.keys.live!=m+1)std::abort();
  for(I i=0;i<=m;i++)if(t.position(k[i])!=i+1||!eq(t.values.at(i),v[i]))std::abort();
  printf("%s,%ld,threshold,%.4f,%lu\n",type,long(n),std::chrono::duration<double,std::nano>(end-start).count(),(unsigned long)walk<K,V>(t));continue;
 }
 if(name!="grow")t.reserve(n);
 if(!fill)for(I i=0;i<n;++i)t.put(k[i],v[i]);
 if(name=="boundary"){
 if(t.keys.limit!=n)continue;
 auto start=std::chrono::steady_clock::now();t.put(k[n],v[n]);auto end=std::chrono::steady_clock::now();
 if(t.keys.live!=n+1||t.position(k[n])!=n+1||!eq(t.values.at(n),v[n]))std::abort();
 printf("%s,%ld,boundary,%.4f,%lu\n",type,long(n),std::chrono::duration<double,std::nano>(end-start).count(),(unsigned long)walk<K,V>(t));continue;
 }
 I reps=(name=="hit"||name=="miss"||name=="walk")?32:1;
 I count=name=="churn"?std::min<I>(n,64):n;
 U s=0;
 auto timed=[&](auto f){auto start=std::chrono::steady_clock::now();for(I r=0;r<reps;++r)f();
 auto end=std::chrono::steady_clock::now();return std::chrono::duration<double,std::nano>(end-start).count()/(count*reps);};
 double ns;
 if(fill)ns=timed([&]{for(I i=0;i<n;++i)t.put(k[i],v[i]);});
 else if(name=="hit"||name=="miss"){I off=name=="miss"?n:0;ns=timed([&]{for(I i:ids)s+=t.position(k[i+off]);});if(s!=(off?0:U(n*(n+1)/2*reps)))std::abort();}
 else if(name=="replace")ns=timed([&]{for(I i:ids)t.replace(k[i],v[i+n]);});
 else if(name=="walk")ns=timed([&]{asm volatile("":::"memory");s+=walk<K,V>(t);});
 else ns=timed([&]{for(I j=0;j<count;++j){I i=ids[j];s+=t.remove(k[i]);t.put(k[i],v[i]);}});
 std::vector<I> order(n);std::iota(order.begin(),order.end(),0);
 if(name=="churn"){if(s!=count)std::abort();for(I j=0;j<count;++j){auto it=std::find(order.begin(),order.end(),ids[j]);order.erase(it);order.push_back(ids[j]);}}
 check(t,order,name=="replace"?n:0);
 printf("%s,%ld,%s,%.4f,%lu\n",type,long(n),op,ns,(unsigned long)(s+walk<K,V>(t)));
 }}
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
int main(int argc,char**argv){if(getenv("STRESS"))stress();I n=argc>1?atoi(argv[1]):128;run<I,I>("ii",n);run<S,I>("si",n);run<I,S>("is",n);run<I,N>("iv",n);run<S,N>("sv",n);}
