// Compile twice, once with -DPROVIDER. A compact header requires an external
// layout at destruction. The production owner carries the evidence out of unit.
#include "sequence.hpp"
#include <cassert>
#include <new>
#include <utility>
using scpp_ir::sequence;
using scpp::detail::element_layout;
using scpp::detail::vector_element_layout;
struct Compact { unsigned char* data; uint32_t live, capacity; };
static_assert(sizeof(Compact) == 16 && sizeof(sequence) == 24);
static_assert(alignof(Compact) == 8 && alignof(sequence) == 8);
struct alignas(64) Item {
    static inline int live, before_failure = -1, moves;
    int value;
    explicit Item(int n) : value(n) { ++live; }
    Item(const Item& other) : value(other.value) {
        if (before_failure == 0) throw 42;
        if (before_failure > 0) --before_failure;
        ++live;
    }
    Item(Item&& other) noexcept : value(other.value) { ++live; ++moves; }
    Item& operator=(Item&&) noexcept = default;
    ~Item() { assert(live > 0); --live; }
};
Compact compact(const element_layout&, const void*);
sequence rows();
#ifdef PROVIDER
Compact compact(const element_layout& layout, const void* input) {
    auto data = static_cast<unsigned char*>(::operator new(layout.width, std::align_val_t(layout.alignment)));
    try { layout.copy(&layout, data, static_cast<const unsigned char*>(input), 1); }
    catch (...) { ::operator delete(data, std::align_val_t(layout.alignment)); throw; }
    return {data, 1, 1};
}
sequence rows() {
    sequence child(vector_element_layout<Item>);
    child.checked_reserve(4);
    for (int i = 0; i != 4; ++i) {
        Item x(i);
        child.append_copy(&x);
    }
    sequence parent(vector_element_layout<sequence>);
    parent.checked_reserve(1);
    parent.append_copy(&child);
    return parent;
}
#else
static bool fail;
static unsigned allocations;
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t size) {
    ++allocations;
    if (std::exchange(fail, false)) throw std::bad_alloc();
    return __real__Znwm(size);
}
static void release(Compact value, const element_layout& layout) {
    layout.destroy(&layout, value.data, value.live);
    ::operator delete(value.data, std::align_val_t(layout.alignment));
}
static void check() {
    Item input(17);
    auto& layout = vector_element_layout<Item>;
    auto c = compact(layout, &input);
    assert(Item::live == 2);
    release(c, layout);
    auto a = rows();
    sequence b(a);
    a.clear();
    auto& child = scpp_ir::sequence_slot<sequence>(b, 0);
    assert(Item::live == 5 && child.size() == 4);
    Item::moves = 0;
    child.checked_reserve(8);
    assert(Item::moves == 4 && Item::live == 5 && uintptr_t(child.data()) % 64 == 0);
    sequence dst(layout);
    dst.checked_reserve(1);
    dst.append_copy(&input);
    for (int i = 0; i < 4; ++i) {
        Item::before_failure = i;
        try { dst = child; assert(false); } catch (int error) { assert(error == 42); }
        assert(Item::live == 6 && dst.size() == 1 && scpp_ir::sequence_slot<Item>(dst, 0).value == 17);
        assert(child.size() == 4 && scpp_ir::sequence_slot<Item>(child, i).value == i);
    }
    Item::before_failure = 0;
    try { child.append_copy(child.data()); assert(false); } catch (int error) { assert(error == 42); }
    assert(Item::live == 6 && child.size() == 4);
    Item::before_failure = -1;
    auto& alias = dst;
    dst = alias;
    dst = child;
    auto moved = std::move(dst);
    assert(dst.size() == 0 && moved.size() == 4 && Item::live == 9);
    auto data = b.data();
    fail = true;
    try { b.checked_reserve(2); assert(false); } catch (const std::bad_alloc&) {}
    assert(!fail && b.data() == data && b.size() == 1 && Item::live == 9);
    sequence words(vector_element_layout<int64_t>);
    auto start = allocations;
    words.checked_reserve(4096);
    for (int64_t n = 0; n != 4096; ++n) words.append_copy(&n);
    assert(allocations == start + 1);
}
int main() {
    check();
    assert(!Item::live);
}
#endif
