// Exercise partial acquisition in the second row, self replacement, relocation and erase.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "buffer_record.hpp"
#include <cassert>
#include <utility>
using namespace scpp_ir;

struct tracked {
    static inline int live, budget = -1;
    int value;
    explicit tracked(int v) : value(v) { ++live; }
    tracked(const tracked& src) : value(src.value) {
        if (budget == 0) throw 17;
        if (budget > 0) --budget;
        ++live;
    }
    tracked(tracked&& src) noexcept : value(src.value) { ++live; }
    tracked& operator=(tracked&&) noexcept = default;
    ~tracked() { --live; }
};

struct row {
    buffer_owner<tracked> a, b;
};
static_assert(sizeof(row) == 32 && alignof(row) == 8);
static constexpr const sequence_layout* children[] = {&buffer_owner<tracked>::layout, &buffer_owner<tracked>::layout};
static constexpr buffer_record_layout policy{
    {sizeof(row), alignof(row), buffer_record_layout::copy, buffer_record_layout::move,
     buffer_record_layout::destroy, buffer_record_layout::shift}, children,
    [](void* p) noexcept { ::new (p) row{}; }
};

static void check(const sequence_layout& l) {
    tracked first(3), second(9);
    row src[2];
    for (auto& r : src) {
        buffer_grow(r.a.layout, r.a, 1);
        buffer_grow(r.b.layout, r.b, 1);
        buffer_append(r.a.layout, r.a, &first);
        buffer_append(r.b.layout, r.b, &second);
    }
    assert(tracked::live == 6);
    auto input = reinterpret_cast<unsigned char*>(src);
    alignas(row) unsigned char storage[sizeof(src)];
    for (int fail = 0; fail < 4; ++fail) {
        tracked::budget = fail;
        try { l.copy(&l, storage, input, 2); assert(false); }
        catch (int error) { assert(error == 17); }
        assert(tracked::live == 6);
    }
    tracked::budget = -1;
    buffer_header h{};
    buffer_grow(l, h, 2);
    buffer_append(l, h, input);
    buffer_append(l, h, input + l.width);
    buffer_grow(l, h, 5);
    assert(tracked::live == 10);
    auto old = buffer_record_layout::field(h.data).data;
    assert(old != src[0].a.data);
    buffer_write(l, h, 0, h.data);
    tracked::budget = 1;
    try { buffer_write(l, h, 0, h.data + l.width); assert(false); }
    catch (int error) { assert(error == 17); }
    assert(tracked::live == 10 && buffer_record_layout::field(h.data).data == old);
    tracked::budget = -1;
    buffer_write(l, h, 0, h.data + l.width);
    assert(tracked::live == 10);
    l.shift_left(&l, h.data, 1);
    buffer_truncate(l, h, 1);
    assert(tracked::live == 8);
    assert(reinterpret_cast<tracked*>(buffer_record_layout::field(h.data).data)->value == 3);
    buffer_drop(l, h);
    assert(tracked::live == 6);
}
int main() {
    check(policy.range);
    assert(!tracked::live);
    auto raw = policy;
    raw.begin = nullptr;
    check(raw.range);
    assert(!tracked::live);
}
