// Exercise partial acquisition in the second row, self replacement, relocation and erase.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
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
static int retired;
static constexpr record_field children[] = {{0, &buffer_owner<tracked>::layout, 32, 0}, {16, &buffer_owner<tracked>::layout, 32, 0}};
static constexpr buffer_record_layout policy{
    {sizeof(row), alignof(row), buffer_record_layout::copy, buffer_record_layout::move,
     buffer_record_layout::destroy, buffer_record_layout::shift, buffer_record_layout::release}, children,
    [](void* p) noexcept { ::new (p) row{}; }, 2, [](const void*) noexcept { ++retired; }
};

static void check(const sequence_layout& l) {
    retired = 0;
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
    auto old = reinterpret_cast<buffer_header*>(h.data)->data;
    assert(old != src[0].a.data);
    buffer_write(l, h, 0, h.data);
    tracked::budget = 1;
    try { buffer_write(l, h, 0, h.data + l.width); assert(false); }
    catch (int error) { assert(error == 17); }
    assert(tracked::live == 10 && reinterpret_cast<buffer_header*>(h.data)->data == old);
    tracked::budget = -1;
    buffer_write(l, h, 0, h.data + l.width);
    assert(tracked::live == 10);
    assert(retired == 0);
    buffer_erase(l, h, 0);
    assert(retired == 1);
    assert(tracked::live == 8);
    assert(reinterpret_cast<tracked*>(reinterpret_cast<buffer_header*>(h.data)->data)->value == 3);
    buffer_drop(l, h);
    assert(retired == 2);
    assert(tracked::live == 6);
}
// Fail before and after each ordinary and embedded acquisition, including row two.
struct mixed_row {
    tracked head{1};
    inline_owner<uint32_t, 4, 24, tracked> embedded;
    wide_buffer_owner<tracked> wide;
    tracked tail{2};
};
static constexpr record_field members[] = {
    {offsetof(mixed_row, head), &buffer_owner<tracked>::layout, 0, 0},
    {offsetof(mixed_row, embedded), &buffer_owner<tracked>::layout, 32, 4},
    {offsetof(mixed_row, wide), &buffer_owner<tracked>::layout, 64, 0},
    {offsetof(mixed_row, tail), &buffer_owner<tracked>::layout, 0, 0},
};
static void check_mixed(bool typed) {
    buffer_record_layout layout{
        {sizeof(mixed_row), alignof(mixed_row), buffer_record_layout::copy, buffer_record_layout::move,
         buffer_record_layout::destroy, buffer_record_layout::shift, buffer_record_layout::release}, members, nullptr, 4
    };
    if (typed) layout.begin = [](void* p) noexcept {
        auto r = ::new (p) mixed_row{};
        end_default(r->head);
        end_default(r->tail);
    };
    mixed_row rows[2];
    for (auto& r : rows) {
        r.embedded.ref().append(&r.head);
        buffer_grow(r.wide.layout, r.wide, 1);
        buffer_append(r.wide.layout, r.wide, &r.tail);
    }
    assert(tracked::live == 8);
    auto src = reinterpret_cast<unsigned char*>(rows);
    alignas(mixed_row) unsigned char storage[sizeof(rows)], moved[sizeof(rows)];
    auto l = &layout.range;
    for (int fail = 0; fail < 8; ++fail) {
        tracked::budget = fail;
        try { l->copy(l, storage, src, 2); assert(false); }
        catch (int error) { assert(error == 17); }
        assert(tracked::live == 8);
    }
    tracked::budget = -1;
    l->copy(l, storage, src, 2);
    l->move(l, moved, storage, 2);
    l->discard(storage, 2);
    assert(tracked::live == 16);
    l->shift_left(l, moved, 1);
    l->destroy(l, moved, 2);
    assert(tracked::live == 8);
}

int main() {
    check_mixed(true);
    check_mixed(false);
    assert(!tracked::live);
    check(policy.range);
    assert(!tracked::live);
    auto raw = policy;
    raw.begin = nullptr;
    check(raw.range);
    assert(!tracked::live);
}
