// Test the actual emitted record and methods. Injection is confined to this binary.
#include <cassert>
#include <initializer_list>
#include <new>
#include <utility>
#ifdef CPP
#include "ops.cpp"
using namespace scpp_scalar;
#else
#include "sequence.hpp"
#include "compact_buffer.hpp"
struct r_ByteText { scpp_ir::buffer_owner<uint8_t> f_bytes; };
extern "C" {
void fn_Q_8_ByteText_member_4_push(int64_t, r_ByteText&);
void fn_Q_8_ByteText_member_6_append(const r_ByteText&, int64_t, int64_t, r_ByteText&);
int64_t fn_exercise(int64_t, int64_t, int64_t);
}
#endif
static_assert(sizeof(r_ByteText) == 16 && alignof(r_ByteText) == 8);
static int fail_after = -1;
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t n) {
    if (fail_after >= 0 && fail_after-- == 0) throw std::bad_alloc();
    return __real__Znwm(n);
}
int main() {
    r_ByteText s;
    auto& b = s.f_bytes;
    for (int i=0; i<15; ++i) fn_Q_8_ByteText_member_4_push(i, s);
    auto* original = b.data;
    assert(b.live == 16 && b.limit == 16);
    for (int mode : {0,1}) {
        fail_after = 0;
        try {
            if (mode) fn_Q_8_ByteText_member_6_append(s, 1, 14, s);
            else fn_Q_8_ByteText_member_4_push(255, s);
            assert(false);
        } catch (const std::bad_alloc&) {}
        assert(fail_after == -1 && original == b.data && b.live == 16 && b.limit == 16);
        for (int i=0; i<15; ++i) assert(b.data[i] == i);
        assert(!b.data[15]);
    }
    fn_Q_8_ByteText_member_6_append(s, 1, 14, s);
    assert(b.live == 30 && b.data[29] == 0);
    for (int i=0; i<14; ++i) assert(b.data[15+i] == i+1);
    // Exercise cleanup at every allocation in a multi-owner copy and self-append.
    for (int i=0; i<32; ++i) {
        fail_after = i;
        try {
            auto sum = fn_exercise(23,4,3);
            assert(sum == 3*(46+97) && i >= 7);
            return 0;
        } catch (const std::bad_alloc&) { assert(fail_after == -1); }
    }
    return 1;
}
