// Timed stages on identical keys and prebuilt values. Verify outside each stage.
#ifdef USE_SCPP
inline Row& existing(Map& m,const Key& k){ return m.checked_slot(k); }
#else
inline Row& existing(Map& m,const Key& k){ return m.at(k); }
#endif
int main(){
    constexpr int n=1024, reps=512;
    using clock=std::chrono::steady_clock;
    std::vector<Key> keys;
    std::vector<Row> values;
    Map table;
    for(int i=0;i<n;++i){
        keys.emplace_back(("field_"+std::to_string(i)).c_str());
        values.push_back(row(i));
        put(table,keys.back(),values.back());
    }
    std::array<Row*,n> slots;
    for(int i=0;i<n;++i) slots[i]=&existing(table,keys[i]);
    std::array<long long,3> times{};
    for(int r=0;r<reps;++r){
        for(int pass=0;pass<3;++pass){
            int stage=(pass+r)%3;
            auto start=clock::now();
            if(stage==0){
                for(int i=0;i<n;++i) put(table,keys[(i*73+r)&1023],values[(i+pass)&1023]);
            } else if(stage==1){
                for(int i=0;i<n;++i) existing(table,keys[(i*73+r)&1023])=values[(i+pass)&1023];
            } else {
                for(int i=0;i<n;++i) *slots[(i*73+r)&1023]=values[(i+pass)&1023];
            }
            times[stage]+=std::chrono::duration_cast<std::chrono::nanoseconds>(clock::now()-start).count();
            for(int i=0;i<n;++i){
                auto& v=existing(table,keys[(i*73+r)&1023]);
                if(std::memcmp(&v,&values[(i+pass)&1023],sizeof(Row))!=0) std::abort();
            }
        }
    }
    for(auto time:times) std::printf("%.4f ",double(time)/(n*reps));
}
