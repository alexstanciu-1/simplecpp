#include "generic_storage.hpp"
#include <scpp/detail/shared_vector_storage.hpp>
#include <cassert>
#include <cstring>
#include <initializer_list>

using scpp_generic::descriptor;
extern "C" void scpp_g_vpush(const descriptor*, const descriptor*, const void*, const void*, void*);
extern "C" void scpp_g_vat(const descriptor*, const descriptor*, const void*, const void*, void*);

static int live, attempts;
static bool fail;
static void acquire(void* dst, const void* src) {
    ++attempts;
    if (fail) throw 17;
    ::new (dst) int64_t(*static_cast<const int64_t*>(src));
    ++live;
}

int main(int argc, char**) {
    static constexpr scpp::detail::element_layout native{8, 8,
        [](const scpp::detail::element_layout*, unsigned char* dst, const unsigned char* src, size_t n) {
            assert(n == 1);
            acquire(dst, src);
        }, [](const scpp::detail::element_layout*, unsigned char* dst, unsigned char* src, size_t n) noexcept {
            std::memcpy(dst, src, n * 8);
            live += n;
        }, [](const scpp::detail::element_layout*, unsigned char*, size_t n) noexcept { live -= n; }, nullptr};
    static constexpr descriptor element{8, 8,
        [](const descriptor*, void* dst, const void* src) { acquire(dst, src); },
        [](const descriptor*, void*) noexcept { --live; }, nullptr};
    {
        scpp::detail::vector_storage a(native);
        int64_t value = 17, index = 0;
        alignas(int64_t) unsigned char out[8];
        if (argc > 1) {
            for (int64_t bad : {-1L, 0L, INT64_MAX}) {
                try { scpp_g_vat(&element, &element, &a, &bad, out); assert(false); }
                catch (const std::out_of_range& e) { assert(!std::strcmp(e.what(), "sequence_index_out_of_range")); }
            }
            assert(!attempts);
            return 0;
        }
        for (int spare : {0, 1}) {
            if (spare) a.reserve(8);
            auto cap = a.capacity();
            fail = true;
            try { scpp_g_vpush(&element, &element, &a, &value, nullptr); assert(false); }
            catch (int e) { assert(e == 17 && !live && !a.size() && a.capacity() == cap); }
        }
        fail = false;
        while (a.size() < a.capacity()) scpp_g_vpush(&element, &element, &a, &value, nullptr);
        auto before = a.data();
        fail = true;
        try { scpp_g_vpush(&element, &element, &a, before, nullptr); assert(false); }
        catch (int) { assert(a.data() == before && a.size() == 8 && live == 8); }
        try { scpp_g_vat(&element, &element, &a, &index, out); assert(false); }
        catch (int) { assert(live == 8); }
        fail = false;
        scpp_g_vpush(&element, &element, &a, before, nullptr);
        assert(a.size() == 9 && live == 9);
        scpp_g_vat(&element, &element, &a, &index, out);
        assert(*reinterpret_cast<int64_t*>(out) == value && live == 10);
        element.drop(&element, out);
    }
    assert(!live);
}
