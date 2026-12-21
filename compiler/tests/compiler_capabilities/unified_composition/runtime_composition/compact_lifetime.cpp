// Exercise the same external-layout operations used by both emitters.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "buffer_range.hpp"
#include <cassert>
#include <new>
#include <utility>
using namespace scpp_ir;
using scpp::detail::vector_element_layout;

static bool fail;
static unsigned allocations;
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t size) {
    ++allocations;
    if (std::exchange(fail, false)) throw std::bad_alloc();
    return __real__Znwm(size);
}
struct alignas(64) Item {
    static inline int live, moves, countdown = -1;
    int value;
    explicit Item(int n) : value(n) { ++live; }
    Item(const Item& x) : value(x.value) {
        if (countdown == 0) throw 42;
        if (countdown > 0) --countdown;
        ++live;
    }
    Item(Item&& x) noexcept : value(x.value) { ++moves; ++live; }
    Item& operator=(Item&&) noexcept = default;
    ~Item() { assert(live > 0); --live; }
};
static void test() {
    auto& l = vector_element_layout<Item>;
    buffer_owner<Item> a, b;
    buffer_grow(l, a, 4);
    for (int i = 0; i != 4; ++i) {
        Item x(i);
        buffer_append(l, a, &x);
    }
    buffer_grow(l, a, 7);
    assert(Item::live == 4 && Item::moves == 4 && uintptr_t(a.data) % 64 == 0);
    buffer_grow(l, b, 1);
    buffer_append(l, b, a.data);
    auto old = b.data;
    for (int i = 0; i != 4; ++i) {
        Item::countdown = i;
        try { b = a; assert(false); } catch (int error) { assert(error == 42); }
        assert(b.data == old && b.live == 1 && Item::live == 5 && a.live == 4);
    }
    buffer_grow(l, b, 5);
    for (int i = 0; i != 4; ++i) {
        for (auto at : {0, 1}) {
            Item::countdown = i;
            try { buffer_copy_from(l, b, at, a, 0, 4); assert(false); } catch (int error) { assert(error == 42); }
            assert(b.live == 1 && Item::live == 5 && reinterpret_cast<Item*>(b.data)->value == 0);
        }
        Item::countdown = i;
        try { buffer_copy_from(l, a, 1, a, 0, 4); assert(false); } catch (int error) { assert(error == 42); }
        assert(Item::live == 5 && a.live == 4 && reinterpret_cast<Item*>(a.data)[2].value == 2);
    }
    Item::countdown = -1;
    buffer_copy_from(l, b, 0, a, 0, 4);
    buffer_copy_from(l, b, 1, b, 0, 4);
    assert(b.live == 5 && Item::live == 9 && reinterpret_cast<Item*>(b.data)[4].value == 3);
    buffer_truncate(l, b, 1);
    Item::countdown = 0;
    try { buffer_append(l, a, a.data); assert(false); } catch (int error) { assert(error == 42); }
    assert(a.live == 4 && Item::live == 5);
    try { buffer_write(l, a, 1, a.data); assert(false); } catch (int error) { assert(error == 42); }
    assert(reinterpret_cast<Item*>(a.data)[1].value == 1 && Item::live == 5);
    Item::countdown = -1;
    buffer_write(l, a, 1, a.data);
    assert(reinterpret_cast<Item*>(a.data)[1].value == 0 && Item::live == 5);
    auto& alias = a;
    a = alias;
    b = a;
    assert(a.data != b.data && Item::live == 8);
    auto moved = std::move(b);
    assert(!b.data && !b.live && !b.limit && moved.live == 4);
    buffer_truncate(l, moved, 1);
    assert(Item::live == 5 && moved.limit == 4);
    auto before = allocations;
    buffer_owner<int64_t> words;
    assert(allocations == before);
    buffer_grow(words.layout, words, 4096);
    for (int64_t n = 0; n != 4096; ++n) buffer_append(words.layout, words, &n);
    assert(allocations == before + 1);
    old = words.data;
    fail = true;
    try { buffer_grow(words.layout, words, 4097); assert(false); } catch (const std::bad_alloc&) {}
    assert(!fail && words.data == old && words.live == 4096 && words.limit == 4096);
    assert(reinterpret_cast<int64_t*>(words.data)[4095] == 4095);
}
int main() {
    static_assert(sizeof(buffer_owner<Item>) == 16 && sizeof(buffer_owner<int64_t>) == 16);
    test();
    assert(!Item::live);
}
