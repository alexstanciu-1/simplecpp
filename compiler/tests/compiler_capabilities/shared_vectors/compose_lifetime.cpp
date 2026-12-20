#include "generic_storage.hpp"
#include <scpp/detail/shared_vector_storage.hpp>
#include <cassert>
#include <cstring>
#include <stdexcept>

extern "C" void scpp_g_twice(const scpp_generic::descriptor*, const scpp_generic::descriptor*, const void*, const void*, const void*, void*);
extern "C" void scpp_g_append_set(const scpp_generic::descriptor*, const scpp_generic::descriptor*, const void*, const void*, const void*, void*);

static int calls, fail_at;
int main(int argc, char**) {
    using namespace scpp::detail;
    static constexpr element_layout trivial{8, 8, nullptr, nullptr, nullptr, nullptr};
    static constexpr scpp_generic::element_descriptor checked{{8, 8, nullptr, nullptr, nullptr}, 0, 0, nullptr,
        [](const scpp_generic::descriptor*, void* dst, const void* src) {
            if (++calls == fail_at) throw 19;
            std::memmove(dst, src, sizeof(int64_t));
        }};
    int64_t value = 42, old = 7, index = 1;
    vector_storage v(trivial);
    v.append_copy(&old);
    v.append_copy(&old);
    auto at = [&](int i) {
        int64_t result;
        std::memcpy(&result, v.data() + i * 8, 8);
        return result;
    };
    if (argc > 1) {
        index = -1;
        try { scpp_g_twice(&checked, &checked, &v, &index, &value, nullptr); assert(false); }
        catch (const std::out_of_range&) {}
        assert(!calls && at(0) == old && at(1) == old);
        try { scpp_g_append_set(&checked, &checked, &v, &index, &value, nullptr); assert(false); }
        catch (const std::out_of_range&) {}
        assert(!calls && v.size() == 3 && at(2) == value);
        return 0;
    }
    for (fail_at = 1; fail_at <= 2; ++fail_at) {
        calls = 0;
        try { scpp_g_twice(&checked, &checked, &v, &index, &value, nullptr); assert(false); }
        catch (int e) { assert(e == 19); }
        assert(calls == fail_at && at(0) == old && at(1) == (fail_at == 1 ? old : value));
    }
}
