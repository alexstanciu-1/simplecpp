#include "generic_storage.hpp"
#include <scpp/detail/shared_vector_storage.hpp>
#include <cassert>
#include <cstring>
#include <initializer_list>
#include <stdexcept>

extern "C" void scpp_g_vpush(const scpp_generic::descriptor*, const void*, const void*, void*);
extern "C" void scpp_g_vset(const scpp_generic::descriptor*, const scpp_generic::descriptor*, const void*, const void*, const void*, void*);
extern "C" void scpp_g_verase(const void*, const void*, void*);

static int live, shifted;
static bool fail;
int main(int argc, char**) {
    using namespace scpp::detail;
    static constexpr element_layout trivial{8, 8, nullptr, nullptr, nullptr, nullptr};
    int64_t value = 42, result = 0;
    static constexpr scpp_generic::element_descriptor checked{{8, 8, nullptr, nullptr, nullptr}, 0, 0, nullptr,
        [](const scpp_generic::descriptor*, void* dst, const void* src) {
            if (fail) throw 19;
            std::memmove(dst, src, sizeof(int64_t));
        }};
    static constexpr scpp_generic::element_descriptor plain{{8, 8, nullptr, nullptr, nullptr}, 0, 0, nullptr, scpp_generic::replace_bytes};
    if (argc > 1) {
        vector_storage v(trivial);
        v.append_copy(&value);
        for (int64_t index : {-1L, 1L, INT64_MAX}) {
            try { scpp_g_vset(&plain, &plain, &v, &index, &value, nullptr); assert(false); }
            catch (const std::out_of_range& e) { assert(!std::strcmp(e.what(), "sequence_index_out_of_range")); }
            try { scpp_g_vset(&checked, &checked, &v, &index, &value, nullptr); assert(false); }
            catch (const std::out_of_range&) {}
            scpp_g_verase(&v, &index, &result);
            assert(result == 0 && v.size() == 1 && !std::memcmp(v.data(), &value, 8));
        }
        return 0;
    }
    // Exercise aliasing at both replacement providers with a nonzero index and untouched neighbors.
    for (auto* proof : {&plain, &checked}) {
        vector_storage v(trivial);
        v.append_copy(&value);
        result = 0x1122334455667788LL;
        v.append_copy(&result);
        v.append_copy(&value);
        int64_t index = 1;
        scpp_g_vset(proof, proof, &v, &index, v.data() + 8, nullptr);
        assert(!std::memcmp(v.data() + 8, &result, 8));
        unsigned char expected[8];
        std::memcpy(expected, v.data() + 4, 8);
        scpp_g_vset(proof, proof, &v, &index, v.data() + 4, nullptr);
        assert(!std::memcmp(v.data() + 8, expected, 8));
        assert(!std::memcmp(v.data(), &value, 8) && !std::memcmp(v.data() + 16, &value, 8));
    }
    static constexpr element_layout tracked{8, 8,
        [](unsigned char* dst, const unsigned char* src, size_t n) {
            if (fail) throw 17;
            std::memcpy(dst, src, n * 8);
            live += n;
        }, [](unsigned char* dst, unsigned char* src, size_t n) noexcept {
            std::memcpy(dst, src, n * 8);
            live += n;
        }, [](unsigned char*, size_t n) noexcept { live -= n; },
        [](unsigned char* first, size_t n) noexcept {
            shifted += n;
            std::memmove(first, first + 8, n * 8);
        }};
    {
        vector_storage v(tracked);
        for (bool spare : {false, true}) {
            if (spare) v.reserve(8);
            fail = true;
            try { scpp_g_vpush(&checked, &v, &value, nullptr); assert(false); }
            catch (int e) { assert(e == 17 && !v.size() && !live); }
        }
        fail = false;
        for (int i = 0; i < 4; ++i) scpp_g_vpush(&checked, &v, &value, nullptr);
        int64_t index = 1;
        fail = true;
        int64_t incoming = 77;
        try { scpp_g_vset(&checked, &checked, &v, &index, &incoming, nullptr); assert(false); }
        catch (int e) { assert(e == 19 && live == 4 && !std::memcmp(v.data()+8, &value, 8)); }
        fail = false;
        scpp_g_vset(&checked, &checked, &v, &index, &incoming, nullptr);
        scpp_g_vset(&checked, &checked, &v, &index, v.data()+8, nullptr);
        assert(live == 4 && !std::memcmp(v.data()+8, &incoming, 8));
        scpp_g_verase(&v, &index, &result);
        assert(result == 1 && v.size() == 3 && shifted == 2 && live == 3);
    }
    assert(!live);
}
