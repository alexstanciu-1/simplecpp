    // Deliberately identical home bucket and fingerprint. Exercise wraparound,
    // a deleted first candidate, reuse of its bucket, and both position widths.
    constexpr unsigned capacities[] = {6, 8}, positions[] = {128, 300, 66000};
    for(auto capacity : capacities) for(auto physical : positions) {
        scpp::detail::concrete_hash_index index(capacity, physical);
        unsigned pos = physical - 1;
        auto hash = std::uint64_t(capacity - 1);
        index.fast_add(hash,pos);
        index.fast_add(hash+capacity,7);
        std::uint32_t off=0;
        auto a=index.fast_next(hash,off);
        auto b=index.fast_next(hash,off);
        assert(a.position==pos && b.position==7 && index.fast_next(hash,off).position==UINT32_MAX);
        index.erase(a.bucket);
        off=0;
        assert(index.fast_next(hash,off).position==7);
        index.fast_add(hash+2*capacity,13);
        off=0;
        assert(index.fast_next(hash,off).position==13);
    }
