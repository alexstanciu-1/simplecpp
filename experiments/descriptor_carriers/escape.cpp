#include "owner_support.hpp"
#include <cstdint>
#include <utility>
using namespace scpp_ir;
using I = std::int64_t;
struct Cell { I n; };
extern "C" I observe_address(const I*) noexcept;
extern "C" I control_case(I x) {
    auto* a=own_record<Cell>(Cell{x});
    auto* b=take(a);
    auto n=observe_address(&static_cast<Cell*>(require(b))->n);
    drop_unique(b);
    drop_unique(a);
    return n;
}
extern "C" I pointer_case(I x) {
    auto* a=new Cell{x};
    auto* b=std::exchange(a,nullptr);
    auto n=observe_address(&b->n);
    delete b;
    delete a;
    return n;
}
