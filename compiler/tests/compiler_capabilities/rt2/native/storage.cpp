// The isolated core has no knowledge of the concrete callbacks in this client.
#include <scpp/detail/buffer_boot.hpp>
#include "sparse_buffer.hpp"
#include <cassert>
#include <cstdio>
#include <cstdlib>

using namespace sparse;
using scpp_boot::reason;
using scpp_ir::record_field;
using I = int64_t;
extern "C" {
    I scpp_sparse_masks(const void *, I, I);
    I scpp_sparse_retire(const void *, const void *, I);
    I scpp_sparse_erase(const void *, const void *, I);
    I scpp_sparse_insert(const void *, const void *, I, I, const void *const *, I);
    I scpp_sparse_insert_value(const void *, const void *, I, I, const void *);
    I scpp_sparse_replace_value(const void *, const void *, I, const void *);
    I scpp_replace_live(const void *, const void *, const void *);
    I scpp_replace_member(const void *, I, const void *, const void *);
    I scpp_sparse_relocate(const void *, const void *, const void *);
}

template<class F> static void rejects(reason code, F call) {
    try {
        call();
        std::abort();
    } catch (const scpp_boot::failure &error) {
        assert(error.code == code);
        assert(!std::strcmp(error.message, code == reason::index
            ? "buffer_index_out_of_range" : "buffer_capacity_out_of_range"));
    }
}

static void snapshots() {
    Bound<I> slots;
    const auto &layout = slots.layout;
    for (I bad : {0LL, 14LL, -1LL, 4294967296LL}) {
        rejects(reason::capacity, [&] { allocate(slots, layout, bad); });
    }
    for (size_t alignment : {0, 3, 16}) {
        Layout invalid = layout;
        invalid.alignment = alignment;
        rejects(reason::capacity, [&] { allocate(slots, invalid, 15); });
    }
    rejects(reason::index, [&] { scpp_sparse_masks(&slots, 0, 0); });
    for (uint32_t limit : {15, 16, 31, 63, 64, 129}) {
        allocate(slots, layout, limit);
        for (I i = 0; i < limit; ++i) {
            if (i % 3 == 2 && i != 14) continue;
            scpp_sparse_insert_value(&layout, &slots, i, (i * 13 + 127) % 128, &i);
            if (i % 3 == 1) scpp_sparse_erase(&layout, &slots, i);
        }
        assert(slots.ctrl[limit] == sentinel);
        for (uint32_t start = 0; start <= limit; ++start) {
            for (unsigned tag = 0; tag < 128; ++tag) {
                uint64_t bits = scpp_sparse_masks(&slots, start, tag);
                for (unsigned j = 0; j < width; ++j) {
                    const auto code = slots.ctrl[(start + j) % (limit + 1)];
                    assert(((bits >> j) & 1) == (code == tag));
                    assert(((bits >> (16 + j)) & 1) == (code == empty));
                    assert(((bits >> (32 + j)) & 1) == (code == deleted));
                    assert(((bits >> (48 + j)) & 1) == (code < empty));
                }
            }
        }
        assert(scpp_sparse_masks(&slots, limit, 0) < 0);
        for (I bad : {-1, 128}) rejects(reason::index, [&] { scpp_sparse_masks(&slots, 0, bad); });
        rejects(reason::index, [&] { scpp_sparse_masks(&slots, limit + 1, 0); });
        rejects(reason::index, [&] { scpp_sparse_masks(&slots, -1, 0); });
        I value = 42;
        rejects(reason::index, [&] { scpp_sparse_insert_value(&layout, &slots, 0, 1, &value); });
        rejects(reason::index, [&] { scpp_sparse_insert_value(&layout, &slots, 1, 128, &value); });
        const auto snapshot = scpp_sparse_masks(&slots, 0, 127);
        scpp_sparse_erase(&layout, &slots, 0);
        assert((snapshot & 1) && slots.ctrl[limit + 1] == deleted);
        for (I bad : {I(-1), I(0), I(limit), I(limit + 1)}) {
            rejects(reason::index, [&] { scpp_sparse_replace_value(&layout, &slots, bad, &value); });
            rejects(reason::index, [&] { scpp_sparse_erase(&layout, &slots, bad); });
        }
        scpp_sparse_retire(&layout, &slots, 0);
        assert(!slots.live && slots.limit == limit);
        for (unsigned i = 0; i < limit + width; ++i) assert(slots.ctrl[i] == (i == limit ? sentinel : empty));
        scpp_sparse_retire(&layout, &slots, 1);
        assert(!slots.ctrl && !slots.data && !slots.limit);
    }
    byte overlap[] = {0, 1, 2, 3, 4, 5, 6, 7, 8};
    scpp_replace_live(&layout, overlap + 1, overlap);
    for (unsigned i = 1; i <= 8; ++i) assert(overlap[i] == i - 1);
}

// A moved-from cell is live with a null reference. Internal discard releases
// genuine strong references but must never invoke authored retirement.
struct Resource {
    int id, references = 0;
};
struct alignas(64) Cell {
    Resource *resource;
};
static int budget = -1, shells, retirements, last_releases, trace[64];
static bool fail_aligned;
static const Header *observed;
static int withdrawn;

void *operator new(size_t size, std::align_val_t alignment) {
    void *result;
    if (fail_aligned || posix_memalign(&result, size_t(alignment), size)) throw std::bad_alloc();
    return result;
}

void operator delete(void *p, std::align_val_t) noexcept { std::free(p); }

static void release(byte *p, bool retire) noexcept {
    auto *cell = reinterpret_cast<Cell *>(p);
    if (auto *r = cell->resource) {
        if (retire) {
            if (observed) assert(!observed->ctrl || observed->ctrl[withdrawn] >= empty);
            trace[retirements++] = r->id;
        }
        if (!--r->references) ++last_releases;
    }
    cell->~Cell();
    --shells;
}

static constexpr Layout managed{
    sizeof(Cell), alignof(Cell),
    [](const Layout *, byte *dst, const byte *src, size_t n) {
        assert(n == 1);
        if (!budget) throw 17;
        if (budget > 0) --budget;
        auto *cell = ::new (dst) Cell(*reinterpret_cast<const Cell *>(src));
        ++cell->resource->references;
        ++shells;
    },
    [](const Layout *, byte *dst, byte *src, size_t n) noexcept {
        assert(n == 1);
        ::new (dst) Cell{std::exchange(reinterpret_cast<Cell *>(src)->resource, nullptr)};
        ++shells;
    },
    [](const Layout *, byte *p, size_t n) noexcept {
        assert(n == 1);
        release(p, true);
    }, nullptr,
    [](const Layout *, byte *p, size_t n, bool) noexcept {
        assert(n == 1);
        release(p, false);
    }
};

template<class F> static void fails_copy(int after, F call) {
    budget = after;
    try {
        call();
        std::abort();
    } catch (int error) { assert(error == 17); }
    budget = -1;
}

using Record = buffer_record_layout;
static constexpr record_field pair_fields[] = {{0, &managed, 0, 0}, {64, &managed, 0, 0}};
struct Pair {
    Cell first, second;
    static constexpr Record scpp_range{
        {128, 64, Record::copy, Record::move, Record::destroy, Record::shift, Record::release},
        pair_fields, nullptr, 2
    };
};

static void transfers() {
    Resource a{11}, b{101}, c{23};
    Cell key{&a}, value{&b}, other{&c};
    const void *args[] = {&key, &value};
    Bound<Pair> slots, copy;
    const auto &layout = slots.layout;
    allocate(slots, layout, 31);
    assert(!(uintptr_t(slots.data) % 64));
    rejects(reason::index, [&] { scpp_sparse_insert(&layout, &slots, 2, 0, args, 1); });
    fails_copy(1, [&] { scpp_sparse_insert(&layout, &slots, 2, 0, args, 2); });
    assert(!slots.live && !shells && !retirements && slots.ctrl[2] == empty && last_releases == 1);
    for (I i : {0, 6, 10, 30}) scpp_sparse_insert(&layout, &slots, i, i, args, 2);
    observed = &slots;
    withdrawn = 6;
    scpp_sparse_erase(&layout, &slots, 6);
    observed = nullptr;
    assert(trace[0] == 101 && trace[1] == 11 && shells == 6);
    fails_copy(1, [&] { scpp_sparse_insert(&layout, &slots, 6, 5, args, 2); });
    assert(slots.ctrl[6] == deleted && slots.ctrl[38] == deleted && slots.live == 3 && shells == 6);
    auto *member = checked(slots, layout, 10) + 64;
    rejects(reason::index, [&] { scpp_replace_member(&layout, 2, member, &other); });
    fails_copy(0, [&] { scpp_replace_member(&layout, 1, member, &other); });
    assert(b.references == 3 && c.references == 0 && shells == 6);
    budget = 0;
    scpp_replace_member(&layout, 1, member, member);
    budget = -1;
    scpp_replace_member(&layout, 1, member, &other);
    assert(b.references == 2 && c.references == 1 && shells == 6 && retirements == 2);
    copy = slots;
    auto *before = copy.data;
    scpp_sparse_owner_assign(&layout, &copy, &copy);
    assert(copy.ctrl[6] == deleted && copy.ctrl[38] == deleted && copy.data != slots.data);
    fails_copy(4, [&] { copy = slots; });
    assert(copy.data == before && shells == 12 && retirements == 2 && a.references == 6);
    Bound<Pair> moved(std::move(copy));
    assert(!copy.data && !copy.limit && moved.live == 3);
    copy = slots;
    copy = std::move(moved);
    assert(!moved.ctrl && copy.live == 3 && shells == 12 && retirements == 8);
    scpp_sparse_retire(&layout, &copy, 1);
    assert(shells == 6 && retirements == 14);

    I words[129]{};
    buffer_header plan{reinterpret_cast<byte *>(words), 63, 129};
    words[1] = 1;
    words[14] = 11;
    before = slots.data;
    for (I bad : {0, 1, 2, -1, 32}) {
        words[62] = bad;
        rejects(reason::index, [&] { scpp_sparse_relocate(&layout, &slots, &plan); });
        assert(slots.data == before && slots.live == 3 && slots.limit == 31 && shells == 6 && retirements == 14);
    }
    words[62] = 31;
    fail_aligned = true;
    try {
        scpp_sparse_relocate(&layout, &slots, &plan);
        std::abort();
    } catch (const std::bad_alloc &) { fail_aligned = false; }
    assert(slots.data == before && slots.ctrl[6] == deleted && shells == 6 && retirements == 14);
    scpp_sparse_relocate(&layout, &slots, &plan);
    assert(slots.limit == 63 && slots.live == 3 && shells == 6 && retirements == 14);
    std::memset(words, 0, sizeof(words));
    plan.live = 129;
    words[63] = 2;
    words[64] = 15;
    words[128] = 2;
    rejects(reason::index, [&] { scpp_sparse_relocate(&layout, &slots, &plan); });
    words[128] = 63;
    scpp_sparse_relocate(&layout, &slots, &plan);
    assert(slots.limit == 129 && slots.ctrl[63] == 0 && slots.ctrl[64] == 10 && slots.ctrl[128] == 30);
    assert(reinterpret_cast<Cell *>(checked(slots, layout, 64) + 64)->resource == &c);
    assert(shells == 6 && a.references == 3 && b.references == 2 && c.references == 1);
    observed = &slots;
    scpp_sparse_retire(&layout, &slots, 1);
    observed = nullptr;
    assert(!shells && retirements == 20 && last_releases == 4);
    assert(trace[14] == 101 && trace[16] == 23 && trace[18] == 101);
}

// A later dense field can fail after a nested sparse field has been acquired.
static void nested() {
    struct Mixed {
        Header sparse;
        buffer_header dense;
    };
    constexpr record_field fields[] = {
        {offsetof(Mixed, sparse), &managed, record_field::sparse_owner, 0},
        {offsetof(Mixed, dense), &managed, 32, 0}
    };
    const Record record{
        {sizeof(Mixed), alignof(Mixed), Record::copy, Record::move, Record::destroy, Record::shift, Record::release},
        fields, nullptr, 2
    };
    Resource a{3}, b{4};
    Cell first{&a}, second{&b};
    Mixed source;
    I words[15]{};
    buffer_header plan{reinterpret_cast<byte *>(words), 15, 15};
    scpp_sparse_relocate(&managed, &source.sparse, &plan);
    scpp_sparse_insert_value(&managed, &source.sparse, 14, 127, &first);
    scpp_ir::buffer_grow(managed, source.dense, 1);
    scpp_ir::buffer_append(managed, source.dense, &second);
    const int initial = retirements;
    alignas(Mixed) byte out[sizeof(Mixed)], moved[sizeof(Mixed)];
    auto *in = reinterpret_cast<byte *>(&source);
    fails_copy(1, [&] { record.copy(&record.range, out, in, 1); });
    assert(shells == 2 && a.references == 1 && b.references == 1 && retirements == initial);
    record.copy(&record.range, out, in, 1);
    record.move(&record.range, moved, out, 1);
    record.release(&record.range, out, 1, false);
    assert(shells == 4 && a.references == 2 && b.references == 2 && retirements == initial);
    record.destroy(&record.range, moved, 1);
    assert(shells == 2 && trace[initial] == 4 && trace[initial + 1] == 3);
    alignas(Header) byte fresh[sizeof(Header)];
    scpp_sparse_owner_copy(&managed, fresh, &source.sparse);
    assert(a.references == 2);
    scpp_sparse_owner_drop(&managed, fresh);
    record.destroy(&record.range, in, 1);
    assert(!shells && !a.references && !b.references && retirements == initial + 5);
}

int main() {
    snapshots();
    transfers();
    nested();
    std::puts("PASS isolated sparse core, checked snapshots, rollback, nested owners and relocation");
}
