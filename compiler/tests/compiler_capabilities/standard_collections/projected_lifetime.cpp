// Use identical lifetime witnesses for the C++ descriptor and the actual
// generated LLVM assignment. A failed acquisition must leave dst untouched.
#include "generic_storage.hpp"
#include <cassert>
#include <initializer_list>
#include <cstdint>
#include <utility>

struct alignas(64) Cell {
    static inline int live, moved, dropped;
    int data;
    explicit Cell(int n) : data(n) { ++live; }
    ~Cell() { --live; ++dropped; }
};

struct Probe {
    std::size_t width = sizeof(Cell), alignment = alignof(Cell);
    bool fail = false;
    Cell* target = nullptr;

    static Cell* checked(void* p, std::size_t count) {
        assert(count == 1 && reinterpret_cast<std::uintptr_t>(p) % alignof(Cell) == 0);
        return static_cast<Cell*>(p);
    }
    static void copy(const Probe* l, void* dst, const void* src, std::size_t n) {
        auto slot = checked(dst, n);
        if (l->fail) throw std::bad_alloc();
        new (slot) Cell(static_cast<const Cell*>(src)->data);
    }
    static void move(const Probe*, void* dst, void* src, std::size_t n) noexcept {
        new (checked(dst, n)) Cell(std::exchange(checked(src, n)->data, -1));
        ++Cell::moved;
    }
    void discard(void* dst, std::size_t n, bool assigning = false) const noexcept {
        auto slot = checked(dst, n);
        assert(assigning == (slot->data != -1));
        // Retirement observes the published value and can replace it again.
        if (assigning && target) {
            assert(slot != target && target->data == 9);
            target->data = 11;
        }
        slot->~Cell();
    }
    static void destroy(const Probe*, void* dst, std::size_t n) noexcept {
        checked(dst, n)->~Cell();
    }
};

extern "C" void scpp_record_copy(const Probe* l, void* dst, const void* src, std::size_t n) {
    Probe::copy(l, dst, src, n);
}
extern "C" void scpp_record_move(const Probe* l, void* dst, void* src, std::size_t n) noexcept {
    Probe::move(l, dst, src, n);
}
extern "C" void scpp_record_destroy(const Probe* l, void* dst, std::size_t n) noexcept {
    Probe::destroy(l, dst, n);
}
extern "C" void scpp_record_release(const Probe* l, void* dst, std::size_t n, bool assigning) noexcept {
    l->discard(dst, n, assigning);
}
extern "C" void llvm_assign(const scpp_generic::descriptor*, void*, const void*) asm("g.record.assign");

int main() {
    Probe layout;
    scpp_generic::range_value descriptor(layout);
    for (auto assign : {descriptor.assign, llvm_assign}) {
        assert(!Cell::live);
        Cell::dropped = Cell::moved = 0;
        Cell dst(7), src(9);
        layout.fail = true;
        try { assign(&descriptor, &dst, &src); assert(false); }
        catch (const std::bad_alloc&) {}
        assert(dst.data == 7 && src.data == 9 && Cell::live == 2 && !Cell::dropped);
        layout.fail = false;
        assign(&descriptor, &dst, &dst);
        assert(dst.data == 7 && Cell::live == 2 && Cell::moved == 2 && Cell::dropped == 3);
        layout.target = &dst;
        assign(&descriptor, &dst, &src);
        layout.target = nullptr;
        assert(dst.data == 11 && src.data == 9 && Cell::live == 2 && Cell::moved == 4 && Cell::dropped == 6);
    }
    assert(!Cell::live);
}
