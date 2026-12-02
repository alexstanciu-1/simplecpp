#include <scpp/position_index.hpp>
#include "raw.hpp"
#include "inline.hpp"
#ifdef BENCH_COALESCED
#include "generated_coalesce.hpp"
#endif
#include <algorithm>
#include <array>
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <new>
#include <random>
#include <vector>

// Single-threaded allocation census in a separate build from the timer.
static bool counting;
static std::uint64_t allocs, frees, bytes;
#ifdef COUNT_ALLOCATIONS
void* operator new(std::size_t n) {
    if (counting) { ++allocs; bytes += n; }
    if (auto* p = std::malloc(n ? n : 1)) return p;
    throw std::bad_alloc();
}
void operator delete(void* p) noexcept {
    if (counting && p) ++frees;
    std::free(p);
}
void operator delete(void* p, std::size_t) noexcept { ::operator delete(p); }
#endif

constexpr std::int64_t fallback = -1;
#ifdef BENCH_COALESCED
constexpr char third_method[] = "coalesced";
std::int64_t consume(std::int64_t v) { return v; }
#else
constexpr char third_method[] = "inline_optional";
#endif
std::int64_t consume(const scpp::nullable_int64& v) { return v.has_value() ? v.value() : fallback; }
std::int64_t consume(std::uint32_t v) { return v == UINT32_MAX ? fallback : std::int64_t(v); }
std::int64_t consume(std::optional<scpp::int64> v) { return v.value_or(fallback); }

template<class Index, class Key>
std::int64_t measure(const Index& index, const std::vector<Key>& queries, int repeats) {
    std::int64_t sum = 0;
    for (int r = 0; r < repeats; ++r)
        for (auto k : queries) sum += consume(index.find(k));
    return sum;
}

template<class Key>
void fixture(const char* type, int n, int stride, int mode) {
    std::vector<Key> keys(n);
    const std::int64_t base = std::is_unsigned_v<Key> ? std::int64_t(UINT32_MAX) - n*stride : -n*stride/2;
    for (int i = 0; i < n; ++i) keys[i] = static_cast<Key>(base + i*stride);
    std::mt19937 rng(173 + n);
    std::shuffle(keys.begin(), keys.end(), rng);
    scpp::position_index<Key> production(keys.data(), n, mode, 64 << 20);
    scpp::raw_index<Key> raw(keys.data(), n, mode, 64 << 20);
#ifdef BENCH_COALESCED
    // Exercise the generated source expression over exactly the same production index.
    struct immediate {
        const scpp::position_index<Key>& index;
        std::int64_t find(Key key) const { return generated_coalesce(index, key); }
    } small{production};
#else
    scpp::inline_index<Key> small(keys.data(), n, mode, 64 << 20);
#endif
    for (int path = 0; path < 3; ++path) {
        std::vector<Key> queries(32768);
        std::int64_t expected = 0;
        for (auto& key : queries) {
            int pos = rng() % n;
            if (path == 0) key = keys[pos];
            else if (path == 1) key = static_cast<Key>(base + (rng() % (n-1))*stride + 1);
            else key = static_cast<Key>(base - 1 - int(rng()%4096));
            expected += path == 0 ? pos : fallback;
        }
        auto run = [&](int method, int repeats) {
            switch (method) {
            case 0: return measure(production, queries, repeats);
            case 1: return measure(raw, queries, repeats);
            default: return measure(small, queries, repeats);
            }
        };
        for (int m = 0; m < 3; ++m) if (run(m, 1) != expected) std::abort();
#ifdef COUNT_ALLOCATIONS
        constexpr int rounds = 1, repeats = 1;
#else
        constexpr int rounds = 9, repeats = 12;
#endif
        for (int round = 0; round < rounds; ++round) {
            for (int step = 0; step < 3; ++step) {
                int method = (step + round) % 3;
                allocs = frees = bytes = 0;
                counting = true;
                auto start = std::chrono::steady_clock::now();
                auto sum = run(method, repeats);
                auto end = std::chrono::steady_clock::now();
                counting = false;
                if (sum != expected * repeats) std::abort();
                auto elapsed = std::chrono::duration<double, std::nano>(end-start).count();
                std::printf("%s,%d,%d,%s,%s,%s,%d,%zu,%.4f,%llu,%llu,%llu\n",
                    type,n,stride,mode ? "direct" : "hash",
                    path == 0 ? "hit" : path == 1 ? "interior_miss" : "outside_miss",
                    method == 0 ? "production" : method == 1 ? "raw" : third_method, round,
                    queries.size()*repeats, elapsed/(queries.size()*repeats),
                    (unsigned long long)allocs,(unsigned long long)frees,(unsigned long long)bytes);
            }
        }
    }
}
int main() {
    std::puts("type,n,stride,strategy,path,method,round,queries,ns,allocations,frees,bytes");
    for (int n : {64,4096}) for (int stride : {2,128}) for (int mode : {0,1}) {
        fixture<std::int64_t>("int64", n, stride, mode);
        fixture<std::int32_t>("int32", n, stride, mode);
        fixture<std::uint32_t>("uint32", n, stride, mode);
    }
}
