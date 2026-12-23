// Classify integer queries independently of the timed implementation.
// Use the same keys for Abseil, whose internal placements can differ.
template<class V> void candidates(const char* type,I n){
    Table<I,V> t;
    t.reserve(n);
    uint64_t limit=15;
    while(n*8>(limit+1)*7)limit=2*limit+1;
    std::vector<I> slots(limit+1,-1);
    std::vector<I> hits,home,displaced,misses,clean,collision;
    auto classify=[&](I key,bool insert){
        uint64_t h=g_key_hash_word(&key);
        uint64_t start=(h>>7)&limit,first=start;
        bool candidate=false;
        for(uint64_t step=0;step<=limit;){
            uint64_t free=limit;
            for(unsigned lane=0;lane<16;++lane){
                auto i=(start+lane)&limit;
                if(i==limit)continue;
                if(slots[i]==-1){
                    if(free==limit)free=i;
                }else if((g_key_hash_word(&slots[i])&127)==(h&127))candidate=true;
            }
            if(free!=limit){
                if(insert){
                    slots[free]=key;
                    hits.push_back(key);
                    (free==first?home:displaced).push_back(key);
                    t.put(key,make<V>(103+13*I(hits.size()-1)));
#ifndef SWISS
                    if(t.position(key)!=I(free+1))std::abort();
#endif
                }else{
                    if(I(misses.size())<n)misses.push_back(key);
                    auto& bucket=candidate?collision:clean;
                    if(I(bucket.size())<n)bucket.push_back(key);
                }
                return;
            }
            step+=16;start=(start+step)&limit;
        }
        std::abort();
    };
    for(I i=0;i<n;++i) classify(100003+17*i,true);
    for(I i=n;I(collision.size())<n||I(clean.size())<n;++i){
        if(i>n*256)std::abort();
        classify(100003+17*i,false);
    }
    std::mt19937 rng(6731);
    auto time=[&](const char* name,std::vector<I>& queries,bool present){
        if(queries.empty())std::abort();
        std::shuffle(queries.begin(),queries.end(),rng);
        I reps=std::max<I>(8,65536/queries.size());
        uint64_t total=0;
        auto begin=std::chrono::steady_clock::now();
        for(I r=0;r<reps;++r)for(auto& k:queries)total+=bool(t.position(k));
        auto end=std::chrono::steady_clock::now();
        if(total!=present*reps*queries.size())std::abort();
        printf("%s,%ld,%s,%.5f,%zu,%lu\n",type,long(n),name,
            std::chrono::duration<double,std::nano>(end-begin).count()/(reps*queries.size()),
            queries.size(),static_cast<unsigned long>(total));
    };
    time("hit",hits,true);time("home",home,true);time("displaced",displaced,true);
    time("miss",misses,false);time("clean",clean,false);time("collision",collision,false);
}
int main(int argc,char** argv){
    I n=argc>1?atoi(argv[1]):256;
    candidates<I>("ii",n);
    candidates<N>("iv",n);
}
