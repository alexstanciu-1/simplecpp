#include "sequence.hpp"
#include <cassert>
#include <cstdio>

using scpp_ir::sequence;
#ifdef LLVM_OBSERVER
extern "C" void fn_copy_assign(sequence&, sequence&);
extern "C" void fn_move_assign(sequence&, sequence&);
#else
namespace scpp_scalar {
void fn_copy_assign(sequence&, sequence&);
void fn_move_assign(sequence&, sequence&);
}
using namespace scpp_scalar;
#endif

struct copy_failure {};
struct Tracked {
    static inline int constructed, copies, fail_at;
    static inline int destroyed[16]{};
    int value;
    int identity;

    explicit Tracked(int v) : value(v), identity(++constructed) {}
    Tracked(const Tracked& other) : value(other.value) {
        if (++copies == fail_at) throw copy_failure{};
        identity = ++constructed;
    }
    Tracked(Tracked&&) noexcept = default;
    Tracked& operator=(Tracked&&) noexcept = default;
    ~Tracked() { assert(++destroyed[identity] == 1); }
};

static void seed(sequence& seq, int value) {
    // All buffers were reserved while empty. Each seeded element starts with one lifetime.
    ::new (scpp::detail::collection_slot{seq.fresh_slot(sizeof(Tracked))}) Tracked(value);
    seq.finish_append();
}
static Tracked& element(sequence& seq, int index) { return scpp_ir::sequence_slot<Tracked>(seq, index); }

int main() {
    constexpr auto& layout = scpp::detail::vector_element_layout<Tracked>;
    {
        sequence dst(layout);
        dst.reserve(2);
        seed(dst, 8);
        seed(dst, 9);
        {
            sequence src(layout);
            src.reserve(2);
            seed(src, 1);
            seed(src, 2);

            // The first clone succeeds; construction of the second fails.
            Tracked::fail_at = 2;
            try { fn_copy_assign(dst, src); assert(false); }
            catch (const copy_failure&) {}
            assert(Tracked::copies == 2 && Tracked::constructed == 5 && Tracked::destroyed[5] == 1);
            assert(src.size() == 2 && element(src,0).value == 1 && element(src,1).value == 2);
            assert(dst.size() == 2 && element(dst,0).value == 8 && element(dst,1).value == 9);
            assert(element(dst,0).identity == 1 && element(dst,1).identity == 2);
            assert(element(src,0).identity == 3 && element(src,1).identity == 4);
            for (int id = 1; id <= 4; ++id) assert(Tracked::destroyed[id] == 0);

            // Confirm an ordinary successful copy owns independent elements.
            {
                sequence copy(layout);
                fn_copy_assign(copy, src);
                element(copy,0).value = 7;
                assert(element(src,0).value == 1 && Tracked::constructed == 7);
            }

            const int before = Tracked::copies;
            fn_move_assign(dst, src);
            assert(Tracked::copies == before && Tracked::constructed == 7);
            assert(src.size() == 0 && dst.size() == 2);
            assert(element(dst,0).identity == 3 && element(dst,1).identity == 4);
            assert(Tracked::destroyed[1] == 1 && Tracked::destroyed[2] == 1);
        }
        assert(Tracked::destroyed[3] == 0 && Tracked::destroyed[4] == 0);
    }
    for (int id = 1; id <= Tracked::constructed; ++id) assert(Tracked::destroyed[id] == 1);
    std::puts("failed copy preserved both; move copied zero; all seven lifetimes destroyed once");
}
