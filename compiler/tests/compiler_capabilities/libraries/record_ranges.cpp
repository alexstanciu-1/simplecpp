// Exercise partial acquisition in the second row, self replacement, relocation and erase.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
#include "buffer_record.hpp"
#include <cassert>
#include <utility>
#include <memory>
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

extern "C" void scpp_buffer_construct_repeated(const sequence_layout*, buffer_header*, uint64_t, const void*);
extern "C" void scpp_buffer64_construct_repeated(const sequence_layout*, wide_buffer_header*, uint64_t, const void*);

template<class Count>
static void repeat(bool bridge, const sequence_layout& l, basic_buffer_header<Count>& h, uint64_t n, const void* src) {
    if (!bridge) buffer_construct_repeated(l, h, n, src);
    else if constexpr (sizeof(Count) == 4) scpp_buffer_construct_repeated(&l, &h, n, src);
    else scpp_buffer64_construct_repeated(&l, &h, n, src);
}

template<class T, class Count>
static void plain(bool bridge, T value) {
    const auto& l = buffer_owner<T>::layout;
    basic_buffer_header<Count> h{};
    repeat(bridge, l, h, 0, &value);
    if constexpr (sizeof(Count) == 8) {
        // An impossible requested byte extent must fail before touching storage.
        h.limit = UINT64_MAX;
        try { repeat(bridge, l, h, PTRDIFF_MAX / sizeof(T) + 1, &value); assert(false); }
        catch (...) { assert(!h.live && !h.data); }
        h.limit = 0;
    }
    buffer_grow(l, h, 8);
    buffer_append(l, h, &value);
    for (auto n : {uint64_t(8), UINT64_MAX}) {
        try { repeat(bridge, l, h, n, h.data); assert(false); }
        catch (...) { assert(h.live == 1); }
    }
    repeat(bridge, l, h, 7, h.data);
    assert(h.live == 8);
    for (size_t i = 0; i < h.live; ++i) assert(reinterpret_cast<T*>(h.data)[i] == value);
    buffer_drop(l, h);
}

// Each successful private acquisition owns a last strong reference. Its
// release is observable even when retirement of the enclosing row is silent.
struct hold {
    static inline int released, budget;
    std::shared_ptr<int> resource;
    hold() = default;
    hold(const hold&) {
        if (!budget--) throw 17;
        resource = std::shared_ptr<int>(new int(1), [](int* p) { ++released; delete p; });
    }
    hold(hold&&) noexcept = default;
    hold& operator=(hold&&) noexcept = default;
};

static void owners(bool bridge) {
    const auto& l = buffer_owner<hold>::layout;
    hold src;
    buffer_header h{};
    buffer_grow(l, h, 4);
    hold::budget = 3;
    hold::released = 0;
    try { repeat(bridge, l, h, 4, &src); assert(false); }
    catch (int error) { assert(error == 17); }
    assert(!h.live && hold::released == 3);
    buffer_drop(l, h);
}

static void check(const sequence_layout& l, bool bridge) {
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
    // Fail at each member of each new row. The borrowed fill is in the old prefix.
    for (int fail = 0; fail < 6; ++fail) {
        tracked::budget = fail;
        try { repeat(bridge, l, h, 3, h.data); assert(false); }
        catch (int error) { assert(error == 17); }
        assert(h.live == 2 && retired == 0 && tracked::live == 10);
        assert(reinterpret_cast<buffer_header*>(h.data)->data == old);
    }
    tracked::budget = -1;
    repeat(bridge, l, h, 3, h.data);
    assert(h.live == 5 && retired == 0 && tracked::live == 16);
    buffer_truncate(l, h, 2);
    assert(retired == 3 && tracked::live == 10);
    retired = 0;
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

// Both cases share the first slot. Only the second owns a second slot.
// The empty case must acquire nothing, even when the next copy would throw.
static void check_alternatives() {
    struct reading { int64_t tag; tracked a, b; };
    static constexpr record_field slots[] = {
        {offsetof(reading, tag), &buffer_owner<int64_t>::layout, 0, 0},
        {offsetof(reading, a), &buffer_owner<tracked>::layout, record_field::tagged, 0},
        {offsetof(reading, a), &buffer_owner<tracked>::layout, record_field::tagged, 1},
        {offsetof(reading, b), &buffer_owner<tracked>::layout, record_field::tagged, 1},
    };
    const buffer_record_layout layout{
        {sizeof(reading), alignof(reading), buffer_record_layout::copy, buffer_record_layout::move,
         buffer_record_layout::destroy, buffer_record_layout::shift, buffer_record_layout::release}, slots, nullptr, 4
    };
    reading rows[] = {{0, tracked(1), tracked(2)}, {2, tracked(3), tracked(4)}, {1, tracked(5), tracked(6)}};
    auto src = reinterpret_cast<unsigned char*>(rows);
    alignas(reading) unsigned char storage[sizeof(rows)], moved[sizeof(rows)];
    auto l = &layout.range;
    for (int fail = 0; fail < 3; ++fail) {
        tracked::budget = fail;
        try { l->copy(l, storage, src, 3); assert(false); }
        catch (int error) { assert(error == 17); }
        assert(tracked::live == 6);
    }
    tracked::budget = 3;
    l->copy(l, storage, src, 3);
    assert(tracked::live == 9);
    l->move(l, moved, storage, 3);
    l->discard(storage, 3);
    assert(tracked::live == 9);
    l->shift_left(l, moved, 2);
    l->destroy(l, moved, 3);
    assert(tracked::live == 6);
    tracked::budget = -1;
}

static void check_guarded() {
    struct slot { alignas(tracked) unsigned char storage[sizeof(tracked)]; unsigned char live; };
    static constexpr record_field field{0, &buffer_owner<tracked>::layout, 0, offsetof(slot, live)};
    const buffer_record_layout layout{
        {sizeof(slot), alignof(slot), buffer_record_layout::copy, buffer_record_layout::move,
         buffer_record_layout::destroy, buffer_record_layout::shift, buffer_record_layout::release}, &field, nullptr, 1
    };
    slot rows[3]{}, copied[3]{}, moved[3]{};
    for (auto i : {0, 2}) {
        ::new (rows[i].storage) tracked(i);
        rows[i].live = 1;
    }
    const auto* l = &layout.range;
    auto bytes = [](slot* p) { return reinterpret_cast<unsigned char*>(p); };
    tracked::budget = 1;
    try { l->copy(l, bytes(copied), bytes(rows), 3); assert(false); }
    catch (int error) { assert(error == 17); }
    assert(tracked::live == 2 && !copied[0].live);
    tracked::budget = -1;
    l->copy(l, bytes(copied), bytes(rows), 3);
    l->move(l, bytes(moved), bytes(copied), 3);
    l->discard(bytes(copied), 3);
    assert(tracked::live == 4 && !moved[1].live);
    l->destroy(l, bytes(moved), 3);
    l->destroy(l, bytes(rows), 3);
}

int main() {
    check_guarded();
    assert(!tracked::live);
    check_alternatives();
    assert(!tracked::live);
    check_mixed(true);
    check_mixed(false);
    assert(!tracked::live);
    for (bool bridge : {false, true}) {
        plain<unsigned char, uint32_t>(bridge, 0xe7);
        plain<int64_t, uint64_t>(bridge, 0x123456789abcdefLL);
        owners(bridge);
        check(policy.range, bridge);
        assert(!tracked::live);
        auto raw = policy;
        raw.begin = nullptr;
        check(raw.range, bridge);
        assert(!tracked::live);
    }
}
