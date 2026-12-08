static size_t heap_bytes() {
    auto m = mallinfo2();
    return m.uordblks + m.hblkhd;
}

static int benchmark(int percent) {
    const unsigned n = std::getenv("SMALL_SCOPE") ? 1000 : 100000, passes = 2000000 / n;
    const unsigned extras = n * percent / 100;
    std::vector<unsigned> order(n);
    std::iota(order.begin(), order.end(), 0);
    std::shuffle(order.begin(), order.end(), std::mt19937(42));
    const auto before = heap_bytes();
    std::vector<Decl> owners;
    owners.reserve(n + extras);
    std::vector<scpp_records::Symbol> heads(n);
    Links scope;
    for (unsigned i = 0; i < n + extras; ++i) {
        owners.push_back(PROJECT_NODE(owner_FuncNode::make()));
        if (i < n) heads[i].head = Weak(owners.back());
        else {
            auto index = order[i-n];
            scope.link(owners[index], owners.back());
#if FLAG
            heads[index].ambiguous = true;
#endif
        }
    }
    const auto bytes = heap_bytes() - before;
    std::shuffle(order.begin(), order.end(), std::mt19937(123));
    auto scan = [&]() {
        unsigned total = 0;
        for (auto i : order) {
            auto head = heads[i].head.lock();
            if (!head) std::abort();
            // Model a consumer observing the live owner without timing its work.
            asm volatile("" : : "m"(head) : "memory");
#if FLAG
            total += heads[i].ambiguous ? 2 : 1;
#else
            total += scope.next(head) ? 2 : 1;
#endif
        }
        if (total != n + extras) std::abort();
    };
    scan();
    auto start = std::clock();
    for (unsigned p = 0; p < passes; ++p) scan();
    double ns = 1e9 * (std::clock() - start) / CLOCKS_PER_SEC / (n * passes);
    size_t retained_buckets = 0;
#if SPARSE
    for (unsigned i = 0; i < n; ++i) scope.clear(owners[i]);
    if (!scope.edges.empty()) std::abort();
    retained_buckets = scope.edges.bucket_count();
#endif
    std::printf("%zu %zu %zu %zu %zu %.3f %.3f\n", sizeof(heads[0]), sizeof(heads[0].status), sizeof(scpp_records::FuncNode), sizeof(Links), retained_buckets,
                double(bytes)/(n+extras), ns);
    return 0;
}
