// Call the actual exported methods with a throwing copy provider. The generated
// prototypes check the argument types and field order against the published ABI.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "generic_storage.hpp"
#include "exports.hpp"
#include <cassert>
using scpp_ir::buffer_owner;

struct tracked {
    static inline int live, budget = -1;
    int64_t n;
    explicit tracked(int64_t v) : n(v) { ++live; }
    tracked(const tracked& src) : n(src.n) {
        if (!budget) throw 17;
        if (budget > 0) --budget;
        ++live;
    }
    tracked(tracked&& src) noexcept : n(src.n) { ++live; }
    tracked& operator=(tracked&&) noexcept = default;
    ~tracked() { --live; }
};

template<class T> constexpr scpp_generic::descriptor slot{
    sizeof(T), alignof(T), scpp_generic::copy<T>, scpp_generic::drop<T>, nullptr
};

template<class F> void fail(int after, F f) {
    tracked::budget = after;
    try { f(); assert(false); } catch (int e) { assert(e == 17); }
    tracked::budget = -1;
}

int main() {
    const auto* word = &slot<int64_t>;
    const auto* value = &slot<tracked>;
    const auto* words = &buffer_owner<int64_t>::layout;
    const auto* values = &buffer_owner<tracked>::layout;
    {
        tracked fill(19);
        buffer_owner<tracked> v;
        auto resize = [&](int64_t n) { resize_export(value, word, values, value, &n, &fill, &v, nullptr); };
        resize(1);
        for (int i = 0; i != 4; ++i) {
            fail(i, [&] { resize(5); });
            assert(v.live == 1 && tracked::live == 2);
        }
        resize(5);
        assert(v.live == 5 && tracked::live == 6);
    }
    assert(tracked::live == 0);
    {
        buffer_owner<int64_t> k, hashes, buckets;
        buffer_owner<tracked> v;
        auto hash = [](const void*) -> int64_t { return 1; };
        auto eq = [](const void* a, const void* b) -> int64_t {
            return *static_cast<const int64_t*>(a) == *static_cast<const int64_t*>(b);
        };
        auto put = [&](int64_t key, int64_t n) {
            tracked item(n);
            put_export(value, word, word, hash, values, words, words, value, word, word, eq,
                       &key, &item, &k, &v, &hashes, &buckets, nullptr);
        };
        put(1, 21);
        fail(0, [&] { put(2, 22); });
        fail(0, [&] { put(1, 23); });
        assert(k.live == 1 && v.live == 1 && hashes.live == 1 && tracked::live == 1);
        assert(reinterpret_cast<tracked*>(v.data)->n == 21);
        put(2, 24);
        tracked::budget = 0;
        int64_t key = 1, removed = 0;
        remove_export(word, hash, values, words, words, word, eq, word, word,
                      &key, &k, &v, &hashes, &buckets, &removed);
        assert(removed && k.live == 1 && v.live == 1 && hashes.live == 1 && tracked::live == 1);
        assert(reinterpret_cast<tracked*>(v.data)->n == 24);
        clear_export(values, words, words, &k, &v, &hashes, &buckets, nullptr);
        assert(!k.data && !v.data && !hashes.data && !buckets.data && !tracked::live);
    }
}
