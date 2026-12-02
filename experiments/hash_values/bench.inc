#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <vector>
#include <array>
using key = scpp::string;
struct actions {
    void* (*create)();
    void (*drop)(void*);
    long long (*read)(void*, const key&);
    void (*set)(void*, const key&, long long);
    void (*verify)(const std::vector<key>&);
};
template<class H, class V> constexpr actions bind_hash() {
    return {
        []()->void* { return new H; },
        [](void* h){ delete static_cast<H*>(h); },
        [](void* h,const key& k)->long long {return static_cast<H*>(h)->at(k).id;},
        [](void* h,const key& k,long long n){static_cast<H*>(h)->set(k,payload<V>(n));},
        [](const std::vector<key>& keys){
            H h;
            for(int i=0;i<35;++i) h.set(keys[i],payload<V>(i));
            h.remove(keys[5]);
            H copy=h;
            copy.set(keys[6],payload<V>(91));
            if(h.at(keys[6]).id!=6 || copy.at(keys[6]).id!=91) std::abort();
            scpp::int64 pos=0;
            key found;
            int expected=0;
            while(copy.iteration_next_key(pos,copy.iteration_limit(),found)){
                if(expected==5) ++expected;
                auto row=copy.at(found);
                if(!valid(row) || row.id!=(expected==6?91:expected)) std::abort();
                ++expected;
            }
            if(expected!=35 || copy.size()!=34) std::abort();
            try { copy.at(keys[5]); } catch(const std::out_of_range& e){
                if(!std::strcmp(e.what(),"hash_missing_key")) return;
            }
            std::abort();
        }
    };
}
using timer=std::chrono::steady_clock;
void measure(const actions* models, int count) {
    constexpr int batch=64;
    std::vector<key> keys;
    for(int i=0;i<65;++i){char k[32]; std::snprintf(k,sizeof k,"field_%d",i); keys.emplace_back(k);}
    std::array<double,4> times{};
    long long observed=0;
    int rounds=(256+count-1)/count;
    for(int m=0;m<count;++m){
        const auto& a=models[m];
        a.verify(keys);
        for(int r=0;r<rounds;++r){
            std::array<void*,batch> tables;
            for(auto& h:tables){
                h=a.create();
                for(int i=0;i<31;++i) a.set(h,keys[i],i);
            }
            auto start=timer::now();
            for(int j=0;j<16;++j) for(auto h:tables) observed+=a.read(h,keys[(j*7)%31]);
            auto finish=timer::now();
            times[0]+=std::chrono::duration<double,std::nano>(finish-start).count()/16;
            start=timer::now();
            for(int j=0;j<16;++j) for(auto h:tables) a.set(h,keys[(j*7)%31],j);
            finish=timer::now();
            times[1]+=std::chrono::duration<double,std::nano>(finish-start).count()/16;
            start=timer::now();
            for(auto h:tables) a.set(h,keys[31],31);
            finish=timer::now();
            times[2]+=std::chrono::duration<double,std::nano>(finish-start).count();
            start=timer::now();
            for(auto h:tables) a.set(h,keys[32],32);
            finish=timer::now();
            times[3]+=std::chrono::duration<double,std::nano>(finish-start).count();
            for(auto h:tables){
                if(a.read(h,keys[32])!=32 || a.read(h,keys[31])!=31 || a.read(h,keys[0])!=0) std::abort();
                a.drop(h);
            }
        }
    }
    if(!observed) std::abort();
    for(auto v:times) std::printf("%.4f ",v/(rounds*count*batch));
}
