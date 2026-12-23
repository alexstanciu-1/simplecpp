#include "generic_storage.hpp"
#include <scpp/detail/shared_vector_storage.hpp>
#include <scpp/value_error.hpp>
#include <cassert>
#include <cstring>
#include <initializer_list>
#include <stdexcept>

extern "C" void scpp_g_vreserve(const void*, const void*, void*);
extern "C" void scpp_g_vclear(const void*, void*);
extern "C" void scpp_g_vresize(const scpp_generic::descriptor*, const scpp_generic::descriptor*, const void*, const void*, const void*, void*);

static int live, until_failure;
static constexpr scpp::detail::element_layout layout{8, 8,
    [](const scpp::detail::element_layout*, unsigned char* dst, const unsigned char* src, size_t n) {
        assert(n == 1);
        if (--until_failure == 0) throw 17;
        std::memcpy(dst, src, 8);
        ++live;
    }, [](const scpp::detail::element_layout*, unsigned char* dst, unsigned char* src, size_t n) noexcept {
        std::memcpy(dst, src, n * 8);
        live += n;
    }, [](const scpp::detail::element_layout*, unsigned char*, size_t n) noexcept { live -= n; }, nullptr};

int main(int argc, char**) {
    scpp::detail::vector_storage a(layout);
    int64_t value = 42;
    auto reserve = [&](int64_t n) { scpp_g_vreserve(&a, &n, nullptr); };
    static constexpr scpp_generic::descriptor word{8, 8, scpp_generic::copy<int64_t>, scpp_generic::drop<int64_t>, nullptr};
    auto resize = [&](int64_t n, const void* fill) { scpp_g_vresize(&word, &word, &a, &n, fill, nullptr); };
    if (argc > 1) {
        for (bool fill : {false, true}) {
            auto apply = [&](int64_t n) { if (fill) resize(n, &value); else reserve(n); };
            try { apply(-1); assert(false); }
            catch (const scpp::ValueError& e) {
                assert(!std::strcmp(e.what(), fill ? "negative_vector_size" : "negative_vector_capacity"));
            }
            for (int64_t n : {int64_t(UINT32_MAX) + 1, INT64_MAX}) {
                try { apply(n); assert(false); }
                catch (const std::length_error& e) {
                    assert(!std::strcmp(e.what(), n == INT64_MAX ? "vector_capacity_out_of_range" : "vector_too_large"));
                }
            }
        }
        assert(!a.size() && !a.capacity() && !live);
        return 0;
    }
    resize(2, &value);
    for (bool spare : {false, true}) {
        if (spare) reserve(12);
        const auto cap = a.capacity();
        const auto data = a.data();
        reserve(1);
        assert(a.capacity() == cap && a.data() == data);
        until_failure = 3;
        try { resize(8, data); assert(false); }
        catch (int e) { assert(e == 17); }
        assert(live == 2 && a.size() == 2 && !std::memcmp(a.data(), &value, 8));
    }
    resize(16, a.data());
    assert(live == 16 && !std::memcmp(a.data() + 15 * 8, &value, 8));
    const auto cap = a.capacity();
    resize(3, &value);
    assert(live == 3 && a.size() == 3);
    scpp_g_vclear(&a, nullptr);
    scpp_g_vclear(&a, nullptr);
    assert(!live && !a.size() && a.capacity() == cap);
}
