#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <vector>
#include <string>
#include <unordered_map>
#include <array>
#ifdef USE_SCPP
using Key = scpp::string;
using Map = decltype(App::make0_());
using Row = App::scpp_records::Row0;
inline long long read(const Map& m, const Key& k) { return m.at(k).id; }
inline void put(Map& m, const Key& k, const Row& r) { m.set(k,r); }
#else
using Key = std::string;
using Row = std::array<long long, WIDTH>;
using Map = std::unordered_map<Key, Row>;
inline long long read(const Map& m, const Key& k) { return m.at(k)[0]; }
inline void put(Map& m, const Key& k, const Row& r) { m.insert_or_assign(k,r); }
#endif
inline Row row(long long n) {
#if WIDTH == 8
    return Row{n,n+1,n+2,n+3,n+4,n+5,n+6,n+7};
#else
    return Row{n};
#endif
}
int main() {
    constexpr int n=1024, reps=256;
    using clock=std::chrono::steady_clock;
    std::vector<Key> keys;
    std::vector<Row> values;
    for(int i=0;i<n;++i) {
        keys.emplace_back(("field_"+std::to_string(i)).c_str());
        values.push_back(row(i));
    }
    long long sums[3]={}, checksum=0;
    for(int pass=0;pass<reps;++pass) {
        Map table;
        auto t0=clock::now();
        for(int i=0;i<n;++i) put(table,keys[i],values[i]);
        auto t1=clock::now();
        for(int i=0;i<n;++i) checksum+=read(table,keys[(i*73+pass)&1023]);
        auto t2=clock::now();
        for(int i=0;i<n;++i) put(table,keys[(i*73+pass)&1023],values[(i+1)&1023]);
        auto t3=clock::now();
        for(int i=0;i<n;++i) if(read(table,keys[(i*73+pass)&1023])!=((i+1)&1023)) std::abort();
        sums[0]+=std::chrono::duration_cast<std::chrono::nanoseconds>(t1-t0).count();
        sums[1]+=std::chrono::duration_cast<std::chrono::nanoseconds>(t2-t1).count();
        sums[2]+=std::chrono::duration_cast<std::chrono::nanoseconds>(t3-t2).count();
    }
    if(checksum!=1LL*reps*n*(n-1)/2) std::abort();
    for(auto time:sums) std::printf("%.4f ",double(time)/(n*reps));
}
