#include "../../../tools/api_generator/templates/ownership/application_control.cpp.tpl"
#include <scpp/arithmetic.hpp>
#include <iostream>
#include <new>

namespace {
using Control = scpp::application_control;
using Destroy = void (*)(void*, int64_t);
struct alignas(8) Cell final : Control {
    Destroy destroy;
    bool complete;
    static const lifecycle callbacks;
    Cell(Destroy d, bool ready) : Control(callbacks), destroy(d), complete(ready) {}
};
// Private inline_owner.php ABI. Cell is a non-virtual single-base allocation.
#if defined(__x86_64__)
static_assert(sizeof(Control) == 16 && sizeof(Cell) == 32 && alignof(Cell) == 8);
static_assert(__builtin_offsetof(Control, count) == 0 && __builtin_offsetof(Control, weak_count) == 4);
static_assert(__builtin_offsetof(Control, ops) == 8);
static_assert(__builtin_offsetof(Control::lifecycle, destroy) == 0 && __builtin_offsetof(Control::lifecycle, dispose) == 8);
#endif
const Control::lifecycle Cell::callbacks{
        [](Control* p) noexcept {
            auto* c = static_cast<Cell*>(p);
            if (c->destroy) c->destroy(c + 1, c->complete);
        },
        [](Control* p) noexcept { ::operator delete(static_cast<Cell*>(p)); }
    };

}

extern "C" {
Cell* fresh_alloc(int64_t bytes, Destroy destroy, int64_t ready) {
    return new (::operator new(sizeof(Cell) + bytes)) Cell(destroy, ready);
}
void fresh_complete(Cell* c) noexcept { c->complete = true; }
void* fresh_payload(Cell* c) noexcept { return c + 1; }
void* fresh_require(Cell* c) {
    if (!c) scpp::throw_empty_owner();
    return c + 1;
}
void fresh_drop(Cell** slot) noexcept { if (*slot) (*slot)->release_strong(); }
void fresh_retain(Cell* c) noexcept { if (c) c->retain_strong(); }
Cell* fresh_integer(int64_t value) {
    auto* c = fresh_alloc(sizeof(value), nullptr, 1);
    new (c + 1) int64_t(value);
    return c;
}
void fresh_weak_drop(Cell** slot) noexcept { if (*slot) (*slot)->release_weak(); }
void fresh_weak_retain(Cell* c) noexcept { if (c) c->retain_weak(); }
Cell* fresh_weak(Cell* c) noexcept { fresh_weak_retain(c); return c; }
Cell* fresh_lock(Cell* c) noexcept {
    if (!c || !c->count) return nullptr;
    c->retain_strong();
    return c;
}
bool fresh_present(Cell* c) noexcept { return c && c->count; }
void fresh_print(int64_t n) { std::cout << n; }
void fresh_bytes(const char* p, int64_t length) { std::cout.write(p, length); }
int64_t fresh_divide(int64_t a, int64_t b) { return scpp::int64_divide(a,b); }
}
