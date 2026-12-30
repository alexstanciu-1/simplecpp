// Test-only physical binding. Pool operations come from the emitted ops.phs unit.
// No pointer crosses into source. Exercise the guards without changing RT2B.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "owner_support.hpp"
#include <cassert>
#include <string>
#if __has_feature(address_sanitizer)
#include <sanitizer/asan_interface.h>
#endif

using Words = scpp_ir::buffer_owner<uint32_t>;
static_assert(Words::layout.width == 4 && sizeof(Words) == 16);
#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
int64_t fn_observe(Words&);
int64_t fn_retain_observer(Words&, int64_t);
int64_t fn_release_observer(Words&, int64_t);
void fn_expire(Words&, int64_t);
int64_t fn_expired(const Words&, int64_t);
}
#ifdef CPP
using namespace scpp_scalar;
#endif

struct alignas(8) Header { uint32_t strong, pos; };
struct Watch { Header* owner; uint32_t pos; };
using Pending = scpp_ir::pending_block<Header>;
static_assert(sizeof(Header) == 8 && offsetof(Header, strong) == 0 && offsetof(Header, pos) == 4);
static_assert(sizeof(Watch) == 16);
static int drops;

// Model a completed member whose destruction can reenter the pool.
struct alignas(64) Member {
    Words& words;
    uint32_t pos;
    std::string managed = std::string(80, 'x');
    ~Member() {
        assert(fn_expired(words, pos) && managed.size() == 80);
        auto before = words.limit;
        do { fn_observe(words); } while (words.limit == before);
        assert(fn_expired(words, pos));
        ++drops;
    }
};

// Loading an invalid address is observable under ASan even without dereferencing it.
extern "C" [[gnu::noinline]] Header* checked_address(const Words& words, const Watch& watch) {
    if (fn_expired(words, watch.pos)) return nullptr;
    // A normal load became an unconditional load plus select at -O2.
    // Constrain this single projection in the prototype only.
    return static_cast<const volatile Watch&>(watch).owner;
}

static void probe(Words& words, bool rollback) {
    constexpr size_t alignment = alignof(Member);
    constexpr size_t offset = (sizeof(Header) + alignment - 1) & ~(alignment - 1);
    Watch watch{};
    try {
        Pending block(sizeof(Member), offset, alignment);
        auto& header = block.header();
        assert(!header.strong && !header.pos);
        header.pos = fn_observe(words);
        watch = {&header, header.pos};
        auto* member = ::new (block.storage()) Member{words, header.pos};
        assert(reinterpret_cast<uintptr_t>(member) % alignment == 0);
        assert(!checked_address(words, watch)->strong);
        if (rollback) {
            try { throw 17; }
            catch (...) {
                // One escaping edge before the first ranked member release.
                fn_expire(words, watch.pos);
                member->~Member();
                throw;
            }
        } else {
            header.strong = 1;
            auto* owner = block.publish();
            assert(checked_address(words, watch) == owner);
            owner->strong = 0;
            fn_expire(words, watch.pos);
            member->~Member();
            Pending::dispose(owner, alignment);
        }
    } catch (int error) { assert(rollback && error == 17); }
    assert(fn_release_observer(words, watch.pos) == 1);
#if __has_feature(address_sanitizer)
    __asan_poison_memory_region(&watch.owner, sizeof(watch.owner));
#endif
    assert(fn_retain_observer(words, watch.pos) == 1);
    Watch copy{checked_address(words, watch), watch.pos};
    Watch moved{checked_address(words, watch), watch.pos};
    assert(!copy.owner && !moved.owner);
#if __has_feature(address_sanitizer)
    __asan_unpoison_memory_region(&watch.owner, sizeof(watch.owner));
#endif
    // Force address equality with a different live owner. The old position wins.
    Header replacement{1, 0};
    watch.owner = &replacement;
    assert(!checked_address(words, watch));
    assert(fn_release_observer(words, copy.pos) == 1);
    assert(fn_release_observer(words, moved.pos) == 0);
    assert(fn_release_observer(words, moved.pos) == -1);
}

int main() {
    Words words;
    fn_observe(words); // reserve zero
    probe(words, false);
    probe(words, true);
    assert(drops == 2);
    auto pos = fn_observe(words);
    uint32_t full = 0x7fffffff;
    scpp_ir::buffer_write(words.layout, words, pos, &full);
    assert(fn_retain_observer(words, pos) == -1);
    assert(!fn_expired(words, pos));
}
