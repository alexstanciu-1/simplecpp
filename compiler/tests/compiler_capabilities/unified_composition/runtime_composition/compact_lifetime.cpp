// Exercise the same external-layout operations used by both emitters.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "buffer_range.hpp"
#include "inline_buffer.hpp"
#include <cassert>
#include <array>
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
template<class Count> static void test() {
    Item::moves = 0;
    auto& l = vector_element_layout<Item>;
    {
        basic_buffer_owner<Count, Item> dst;
        buffer_grow(l, dst, 1);
        Item input(17);
        Item::countdown = 0;
        const auto different = l;
        for (const sequence_layout* permission : std::array<const sequence_layout*, 2>{nullptr, &different}) {
            try { buffer_append(l, dst, &input, permission); assert(false); }
            catch (int error) { assert(error == 42); }
            assert(dst.live == 0 && Item::moves == 0 && Item::live == 1);
        }
        buffer_append(l, dst, &input, &l);
        assert(dst.live == 1 && Item::moves == 1 && Item::live == 2);
        assert(reinterpret_cast<Item*>(dst.data)->value == 17);
    }
    assert(Item::live == 0);
    Item::countdown = -1;
    Item::moves = 0;
    basic_buffer_owner<Count, Item> a, b;
    buffer_grow(l, a, 4);
    for (int i = 0; i != 4; ++i) {
        Item x(i);
        buffer_append(l, a, &x);
    }
    buffer_grow(l, a, 7);
    assert(Item::live == 4 && Item::moves == 4 && uintptr_t(a.data) % 64 == 0);
    Item::countdown = 0; // Copying is forbidden. Compaction uses only nonthrowing relocation.
    buffer_compact(l, a, 1);
    assert(a.live == 4 && a.limit == 4 && Item::moves == 8 && Item::live == 4);
    buffer_compact(l, a, 7);
    assert(a.live == 4 && a.limit == 7 && Item::moves == 12 && Item::live == 4);
    Item::countdown = -1;
    buffer_grow(l, b, 1);
    buffer_append(l, b, a.data);
    auto old = b.data;
    for (int i = 0; i != 4; ++i) {
        Item::countdown = i;
        try { b = a; assert(false); } catch (int error) { assert(error == 42); }
        assert(b.data == old && b.live == 1 && Item::live == 5 && a.live == 4);
    }
    for (int i = 0; i != 4; ++i) {
        Item::countdown = i;
        try { buffer_copy_from(l, b, 0, a, 0, 4, 8, true); assert(false); } catch (int error) { assert(error == 42); }
        assert(b.data == old && b.limit == 1 && b.live == 1 && Item::live == 5);
        Item::countdown = i;
        auto original = a.data;
        try { buffer_copy_from(l, a, 1, a, 0, 4, 8, true); assert(false); } catch (int error) { assert(error == 42); }
        assert(a.data == original && a.limit == 7 && a.live == 4 && Item::live == 5);
        assert(reinterpret_cast<Item*>(a.data)[2].value == 2);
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
    {
        auto check = a;
        auto original_moves = Item::moves;
        buffer_copy_from(l, check, 1, check, 0, 2, 12, true);
        auto* values = reinterpret_cast<Item*>(check.data);
        assert(Item::moves == original_moves + 2 && Item::live == 9);
        assert(check.live == 4 && check.limit == 12 && uintptr_t(check.data) % 64 == 0);
        assert(values[0].value == 0 && values[1].value == 0 && values[2].value == 1 && values[3].value == 3);
    }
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
    basic_buffer_owner<Count, int64_t> words;
    assert(allocations == before);
    buffer_grow(words.layout, words, 4096);
    for (int64_t n = 0; n != 4096; ++n) buffer_append(words.layout, words, &n);
    assert(allocations == before + 1);
    old = words.data;
    fail = true;
    try { buffer_grow(words.layout, words, 4097); assert(false); } catch (const std::bad_alloc&) {}
    assert(!fail && words.data == old && words.live == 4096 && words.limit == 4096);
    assert(reinterpret_cast<int64_t*>(words.data)[4095] == 4095);
    fail = true;
    try { buffer_copy_from(words.layout, words, 1, words, 0, 4096, 0, true); assert(false); }
    catch (const std::bad_alloc&) {}
    assert(!fail && words.data == old && words.live == 4096 && words.limit == 4096);
    buffer_copy_from(words.layout, words, 1, words, 0, 4096, 0, true);
    assert(words.live == 4097 && reinterpret_cast<int64_t*>(words.data)[4096] == 4095);
}
// Every valid subrange of a five-element owner, with and without growth.
// Check the snapshot after each possible copy failure, including split copies.
template<class Count> static void ranges() {
    auto& l = vector_element_layout<Item>;
    for (bool self : {false,true}) for (bool grow : {false,true})
    for (int at=0; at<=5; ++at) for (int start=0; start<=5; ++start)
    for (int count=0; count<=5-start; ++count) {
        basic_buffer_owner<Count, Item> dst, other;
        buffer_grow(l, dst, grow ? 5 : 10);
        buffer_grow(l, other, 5);
        for (int i=0; i<5; ++i) {
            Item a(i), b(10+i);
            buffer_append(l, dst, &a);
            buffer_append(l, other, &b);
        }
        auto* original = dst.data;
        auto& source = self ? dst : other;
        for (int fail_at=0; fail_at<=count; ++fail_at) {
            Item::countdown = fail_at;
            try {
                buffer_copy_from(l, dst, at, source, start, count, 10, true);
                assert(fail_at == count);
            } catch (int error) {
                assert(error == 42 && fail_at < count && dst.data == original && dst.limit == (grow ? 5 : 10));
            }
            Item::countdown = -1;
            const bool success = fail_at == count;
            assert(dst.live == (success && at+count > 5 ? at+count : 5));
            assert(Item::live == int(dst.live)+5);
            for (int i=0; i<int(dst.live); ++i) {
                auto expected = success && i>=at && i<at+count ? (self ? 0 : 10)+start+i-at : i;
                assert(reinterpret_cast<Item*>(dst.data)[i].value == expected);
            }
        }
    }
}

template<class Count> static void inline_lifetime() {
    using Owner = inline_owner<Count, 4, 320, Item>;
    auto check_copy=[](const Owner& source) {
        const auto h=source.ref().view();
        const int before=Item::live;
        for (int i=0; i<int(h.live); ++i) {
            Item::countdown=i;
            try { Owner interrupted(source); assert(false); }
            catch (int error) { assert(error==42); }
            assert(Item::live==before && source.ref().view().data==h.data);
        }
        Item::countdown=-1;
        Owner copy(source);
        const auto dest=copy.ref().view();
        assert(dest.data!=h.data && dest.live==h.live);
        assert((dest.data==copy.storage)==(h.live<=4));
        for (size_t i=0;i<h.live;++i)
            assert(reinterpret_cast<Item*>(dest.data)[i].value==reinterpret_cast<Item*>(h.data)[i].value);
    };
    Owner a;
    for (int i=0; i!=4; ++i) {
        Item x(i);
        a.ref().append(&x);
    }
    for (int i=0; i!=4; ++i) {
        Item::countdown=i;
        try { a.ref().transfer(1,&a,0,4,8,true); assert(false); }
        catch (int error) { assert(error==42); }
        const auto h=a.ref().view();
        assert(h.data==a.storage && h.live==4 && h.limit==4 && Item::live==4);
        for (int j=0; j!=4; ++j) assert(reinterpret_cast<Item*>(h.data)[j].value==j);
    }
    Item::countdown=-1;
    check_copy(a);
    auto b=std::move(a);
    assert(!a.ref().view().live && b.ref().view().data==b.storage && Item::live==4);
    b.ref().transfer(1,&b,0,4,8,true);
    check_copy(b);
    auto heap=b.ref().view().data;
    assert(heap!=b.storage && b.ref().view().live==5);
    a.ref().transfer(0,&b,1,4);
    b.ref().transfer(0,&a,0,4);
    a=std::move(b);
    assert(a.ref().view().data==heap && !b.ref().view().live && Item::live==5);
    a.ref().truncate(2);
    check_copy(a);
    Item::countdown=0;
    a.ref().compact(0);
    assert(a.ref().view().data==a.storage && a.ref().view().live==2 && Item::live==2);
    a.ref().compact(8);
    heap=a.ref().view().data;
    assert(heap!=a.storage && a.ref().view().limit==8 && Item::live==2);
    Item::countdown=-1;
    a.ref().truncate(0);
    check_copy(a);
    assert(a.ref().view().data==heap && a.ref().view().limit==8 && !Item::live);
}

static void inline_bytes() {
    using Bytes = inline_owner<uint64_t,23,24,uint8_t>;
    static_assert(sizeof(Bytes)==24);
    Bytes b;
    auto before=allocations;
    for (uint8_t i=0;i<23;++i) b.ref().append(&i);
    auto copy=b;
    assert(allocations==before);
    fail=true;
    try { b.ref().transfer(23,&b,0,1,24,true); assert(false); }
    catch (const std::bad_alloc&) {}
    assert(!fail && b.ref().view().data==b.storage && b.ref().view().live==23);
    assert(!std::memcmp(b.storage,copy.storage,23));
    b.ref().transfer(23,&b,0,1,24,true);
    assert(b.ref().view().limit==24 && !b.ref().view().data[23]);
    auto h=b.ref().view();
    fail=true;
    try { b.ref().compact(48); assert(false); }
    catch (const std::bad_alloc&) {}
    assert(!fail && b.ref().view().data==h.data && b.ref().view().limit==24 && b.ref().view().live==24);
    copy=b;
    assert(copy.ref().view().data!=b.ref().view().data && copy.ref().view().live==24);
}

int main() {
    inline_bytes();
    inline_lifetime<uint32_t>();
    inline_lifetime<uint64_t>();
    static_assert(sizeof(buffer_owner<Item>) == 16 && sizeof(buffer_owner<int64_t>) == 16);
    static_assert(sizeof(wide_buffer_owner<Item>) == 24);
    // The wide request reaches allocation without narrowing. Never allocate 4 GiB.
    wide_buffer_owner<uint8_t> bytes;
    fail = true;
    try { buffer_grow(bytes.layout, bytes, UINT64_C(1) << 32); assert(false); }
    catch (const std::bad_alloc&) {}
    assert(!fail && !bytes.data && !bytes.limit && !bytes.live);
    test<uint32_t>();
    assert(!Item::live);
    test<uint64_t>();
    assert(!Item::live);
    ranges<uint32_t>();
    assert(!Item::live);
    ranges<uint64_t>();
    assert(!Item::live);
}
