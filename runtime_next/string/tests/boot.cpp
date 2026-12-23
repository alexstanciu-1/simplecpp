#include "boot.hpp"
#include <cassert>
#include <new>
#include <cstdlib>
#include <string_view>
extern "C" int64_t fn_Q_export_73656564_70726f6265(int64_t);

static int active, attempts, fail_at;
void* operator new(size_t n) {
    if (++attempts == fail_at) throw std::bad_alloc{};
    auto* p = std::malloc(n ? n : 1);
    if (!p) throw std::bad_alloc{};
    ++active;
    return p;
}
void operator delete(void* p) noexcept { if (p) --active; std::free(p); }
void operator delete(void* p, size_t) noexcept { ::operator delete(p); }

int main() {
    auto probe = fn_Q_export_73656564_70726f6265;
    const auto baseline = active;
    assert(probe(1) == 41 && active == baseline);
    for (auto index : {-1, 3}) {
        try { probe(index); assert(false); }
        catch (const scpp_boot::failure& f) {
            assert(f.code == scpp_boot::reason::index);
            assert(std::string_view(f.message,f.length) == "buffer_index_out_of_range");
        }
        assert(active == baseline);
    }
    for (int i : {1,2}) {
        attempts = 0;
        fail_at = i;
        try { probe(1); assert(false); }
        catch (const std::bad_alloc&) { assert(attempts == i); }
        assert(active == baseline);
    }
}
