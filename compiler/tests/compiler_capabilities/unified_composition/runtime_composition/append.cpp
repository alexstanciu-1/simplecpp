// Call the emitted shared function with live aliases and inject a single allocation failure.
#include "generic_storage.hpp"
#include <scpp/detail/shared_vector_storage.hpp>
#include <cassert>
#include <cstring>
#include <limits>
#include <new>
#include <stdexcept>

using scpp_generic::descriptor;
using scpp_generic::element_descriptor;
using namespace scpp::detail;
extern "C" void scpp_g_append_value(const descriptor*, const descriptor*, const void*, const void*, void*);
static bool fail_next;
static unsigned allocations;
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t n) {
    ++allocations;
    if (fail_next) {
        fail_next = false;
        throw std::bad_alloc();
    }
    return __real__Znwm(n);
}

static constexpr element_layout words{8, 8, nullptr, nullptr, nullptr, nullptr};
static constexpr descriptor word{8, 8, nullptr, nullptr, nullptr};

template<class T>
static void check(T low, T high) {
    static constexpr element_descriptor tag{{sizeof(T), alignof(T), nullptr, nullptr, nullptr},
        std::numeric_limits<T>::min(), std::numeric_limits<T>::max(), nullptr, nullptr};
    vector_storage v(words);
    unsigned growths = 0;
    for (size_t i = 0; i < 129; ++i) {
        T input = i % 2 ? high : low;
        const auto* old = v.data();
        const auto cap = v.capacity();
        if (v.size() == cap) {
            fail_next = true;
            try { scpp_g_append_value(&tag, &word, &v, &input, nullptr); assert(false); }
            catch (const std::bad_alloc&) {}
            assert(!fail_next && v.data() == old && v.size() == i && v.capacity() == cap);
            ++growths;
        }
        const unsigned before = allocations;
        scpp_g_append_value(&tag, &word, &v, &input, nullptr);
        assert(allocations == before + (i == cap));
        assert(v.size() == i + 1);
        for (size_t j = 0; j <= i; ++j) {
            int64_t expected = j % 2 ? high : low;
            assert(!std::memcmp(v.slot(j, 8), &expected, 8));
        }
    }
    assert(growths > 1);
    try { v.checked_reserve(INT64_C(4294967296)); assert(false); }
    catch (const std::length_error&) { assert(v.size() == 129); }
}

static int live, copies;
static bool fail_copy;
struct alignas(64) Item { int64_t n; };

static void check_alias() {
    static constexpr element_layout layout{sizeof(Item), alignof(Item),
        [](const scpp::detail::element_layout*, unsigned char* dst, const unsigned char* src, size_t count) {
            assert(count == 1 && reinterpret_cast<uintptr_t>(dst) % alignof(Item) == 0);
            ++copies;
            if (fail_copy) throw 17;
            ::new (dst) Item{*reinterpret_cast<const Item*>(src)};
            ++live;
        },
        [](const scpp::detail::element_layout*, unsigned char* dst, unsigned char* src, size_t count) noexcept {
            for (size_t i = 0; i < count; ++i) {
                auto* old = reinterpret_cast<Item*>(src + i * sizeof(Item));
                ::new (dst + i * sizeof(Item)) Item{*old};
                old->n = -1;
                ++live;
            }
        },
        [](const scpp::detail::element_layout*, unsigned char*, size_t count) noexcept { live -= static_cast<int>(count); }, nullptr};
    static constexpr descriptor item{sizeof(Item), alignof(Item), nullptr, nullptr, nullptr};
    vector_storage v(layout);
    Item first{73};
    v.reserve(1);
    v.append_copy(&first);
    for (int i = 1; i < 33; ++i) {
        const auto* source = v.slot(0, sizeof(Item));
        const auto capacity = v.capacity();
        fail_copy = true;
        try { scpp_g_append_value(&item, &item, &v, source, nullptr); assert(false); }
        catch (int error) { assert(error == 17); }
        assert(v.data() == source && v.capacity() == capacity && live == i && v.size() == size_t(i));
        fail_copy = false;
        const int before = copies;
        scpp_g_append_value(&item, &item, &v, source, nullptr);
        assert(live == i + 1 && copies == before + 1);
        assert(reinterpret_cast<const Item*>(v.slot(i, sizeof(Item)))->n == 73);
    }
}

int main() {
    check<int8_t>(-123, 7);
    check<uint8_t>(0, 252);
    check<int16_t>(-32000, 256);
    check<uint16_t>(0, 65535);
    check<int32_t>(-2000000000, 91);
    check<uint32_t>(0, 4100000000U);
    check_alias();
    assert(live == 0);
}
