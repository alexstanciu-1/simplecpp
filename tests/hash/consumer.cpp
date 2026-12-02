#include "scpp/hashes.hpp"
#include "allocation_probe.hpp"
#include <cstdio>
#include <cstring>
#include <limits>
#include <stdexcept>
#include <type_traits>
#include <utility>
using namespace scpp;
static void require(bool ok) { if (!ok) throw std::runtime_error("hash consumer proof failed"); }
template<class E, class F> void rejects(F f) { try { f(); } catch(const E&) { return; } throw std::runtime_error("expected rejection"); }
template<class H, class K, class V> concept accepts_set = requires(H h, K k, V v) { h.set(k,v); };
template<class H> concept appends = requires(H h) { h.append(int64{1}); };
template<class H> concept traverses = requires(H h) { h.begin(); h.end(); };
static_assert(!accepts_set<hash_int64_int64, int, int64>);
static_assert(!accepts_set<hash_int64_string, const char*, int64>);
static_assert(!accepts_set<hash_string_int64, int64, const char*>);
static_assert(!appends<hash_int64_string> && appends<hash_int64_int64>);
static_assert(!traverses<hash_int64_int64>);
static_assert(!std::is_reference_v<decltype(std::declval<hash_string_int64>().at(int64{1}))>);
int main() {
    hash_int64_int64 reserved;
    reserved.reserve(int64{0});
    reserved.set(int64{1}, int64{11});
    reserved.set(int64{2}, int64{22});
    reserved.remove(int64{1});
    reserved.reserve(int64{513});
    auto after_reserve = allocation_probe::calls;
    reserved.reserve(int64{100});
    for (int64 i = 3; i <= 514; ++i) reserved.set(i, i);
    require(after_reserve == allocation_probe::calls && reserved.size() == 513 && reserved.at(int64{2}) == 22);
    rejects<std::length_error>([&]{ reserved.reserve(int64{-1}); });
    rejects<std::length_error>([&]{ reserved.reserve(int64{2147483648}); });
    hash_int64_int64 h;
    require(h.empty());
    rejects<std::out_of_range>([&]{ (void)h.at(int64{0}); });
    require(!h.find(int64{0}).has_value());
    h.set(int64{-5},int64{7});
    require(h.append(int64{8})==0);
    h.set(int64{10},int64{9}); h.remove(int64{10});
    require(h.append(int64{9})==1);
    h.set(int64{1},int64{99}); require(h.size()==3);
    require(h.find(int64{1}).value()==99);
    h.set(int64{std::numeric_limits<long long>::max()},int64{3});
    rejects<std::overflow_error>([&]{ h.append(int64{4}); });
    require(h.size()==4);
    auto copy=h; copy.set(int64{1},int64{11}); require(h.at(int64{1})==99);
    auto moved=std::move(copy); require(copy.empty()); copy.append(int64{8});
    auto& self=moved; moved=self; moved=std::move(self); require(moved.size()==4);
    hash_int64_string keys;
    keys.set(string{"12"},int64{12}); keys.set(string{"012"},int64{13});
    keys.set(string{"a\0b",3},int64{14});
    require(keys.size()==3 && keys.at(string{"a\0b",3})==14);
    hash_string_int64 values; values.set(int64{2},string{"hello"});
    auto detached=values.at(int64{2}); values.set(int64{2},string{"changed"});
    require(std::strcmp(detached.data(),"hello")==0);
    require(values.append(string{"next"})==3);
    hash_string_string both;
    string long_key{"a sufficiently long key to require separately owned storage"};
    string long_value{"a sufficiently long value to require separately owned storage"};
    both.set(long_key,long_value);
    auto count=allocation_probe::calls;
    for(int i=0;i<10000;++i) require(both.has(long_key));
    require(allocation_probe::calls==count);
    for(long fail=0;;++fail) {
        hash_string_string destination; destination.set(string{"old"},string{"value"});
        allocation_probe::fail_after=fail;
        bool failed=false;
        try { destination=both; } catch(const std::bad_alloc&) { failed=true; }
        allocation_probe::fail_after=-1;
        if(!failed) { require(destination.has(long_key)); break; }
        require(destination.size()==1 && destination.has(string{"old"}));
    }
    for(long fail=0;;++fail) {
        hash_string_string table=both;
        allocation_probe::fail_after=fail;
        bool failed=false;
        try { table.set(string{"new long key requiring an allocation in its own right"},long_value); }
        catch(const std::bad_alloc&) { failed=true; }
        allocation_probe::fail_after=-1;
        if(!failed) { require(table.size()==2); break; }
        require(table.size()==1 && table.has(long_key));
    }
    allocation_probe::fail_after=0;
    rejects<std::bad_alloc>([&]{ (void)both.at(long_key); });
    rejects<std::bad_alloc>([&]{ (void)both.find(long_key); });
    allocation_probe::fail_after=-1;
    require(both.has(long_key));
    require(both.remove(long_key) && !both.remove(long_key));
    both.clear(); require(both.empty());
    std::puts("hash consumer: all four combinations, failure and ownership proofs; 10000 borrowed lookups: zero allocations");
}
