#include <scpp/owner_access.hpp>
#include <scpp/exception.hpp>
#include <scpp/arithmetic.hpp>
#include <scpp/string/type.hpp>
#include <cstring>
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
struct InterfaceView { Cell* owner; void (*const* methods)(); };
static_assert(sizeof(InterfaceView) == 16 && alignof(InterfaceView) == 8);
void fresh_interface_default(void* dst) noexcept { new (dst) InterfaceView{}; }
void fresh_interface_init(void* dst, Cell* owner, void (*const* methods)()) noexcept { new (dst) InterfaceView{owner, methods}; }
void fresh_interface_copy(void* dst, const InterfaceView* src) noexcept { fresh_retain(src->owner); new (dst) InterfaceView(*src); }
void fresh_interface_drop(InterfaceView* view) noexcept { fresh_drop(&view->owner); view->~InterfaceView(); }
void fresh_interface_return(void* dst, InterfaceView* src) noexcept { new (dst) InterfaceView(*src); src->~InterfaceView(); }
void fresh_interface_replace(InterfaceView* dst, InterfaceView* src) noexcept { std::swap(*dst, *src); }
bool fresh_interface_present(const InterfaceView* view) noexcept { return view->owner != nullptr; }
void* fresh_interface_require(const InterfaceView* src) { return fresh_require(src->owner); }
auto fresh_interface_method(const InterfaceView* src, int64_t slot) noexcept -> void (*)() { return src->methods[slot]; }
void fresh_weak_drop(Cell** slot) noexcept { if (*slot) (*slot)->release_weak(); }
void fresh_weak_retain(Cell* c) noexcept { if (c) c->retain_weak(); }
Cell* fresh_weak(Cell* c) noexcept { fresh_weak_retain(c); return c; }
Cell* fresh_lock(Cell* c) noexcept {
    if (!c || !c->count) return nullptr;
    c->retain_strong();
    return c;
}
bool fresh_present(Cell* c) noexcept { return c && c->count; }
static_assert(sizeof(scpp::string) == 24 && alignof(scpp::string) <= 8);
static_assert(sizeof(scpp::exception) == 16 && alignof(scpp::exception) == 8);
void fresh_exception_default(void* dst) noexcept { new (dst) scpp::exception(); }
void fresh_exception_init(void* dst, const scpp::string* message, int64_t line, const char* file, int64_t size) {
    new (dst) scpp::exception(*message, line, scpp::string(file, size));
}
void fresh_exception_copy(void* dst, const scpp::exception* src) noexcept { new (dst) scpp::exception(*src); }
void fresh_exception_return(void* dst, scpp::exception* src) noexcept {
    new (dst) scpp::exception(static_cast<scpp::exception&&>(*src));
    src->~exception();
}
void fresh_exception_replace(scpp::exception* dst, scpp::exception* src) noexcept { *dst = static_cast<scpp::exception&&>(*src); }
void fresh_exception_drop(scpp::exception* src) noexcept { src->~exception(); }
[[noreturn]] void fresh_exception_raise(const scpp::exception* src) { scpp::throw_exception(*src); }
void fresh_string_default(void* dest) noexcept { new (dest) scpp::string(); }
void fresh_string_init(void* dest, const char* text, int64_t n) { new (dest) scpp::string(text, n); }
void fresh_string_assign_bytes(scpp::string* dest, const char* text, int64_t n) { *dest = scpp::string(text, n); }
void fresh_string_copy(void* dest, const scpp::string* src) { new (dest) scpp::string(*src); }
void fresh_string_return(void* dest, scpp::string* src) noexcept {
    new (dest) scpp::string(static_cast<scpp::string&&>(*src));
    src->~string();
}
void fresh_string_replace(scpp::string* dest, scpp::string* src) noexcept { *dest = static_cast<scpp::string&&>(*src); }
void fresh_string_append(scpp::string* dest, const scpp::string* src) { dest->append(*src); }
bool fresh_string_equal(const scpp::string* a, const scpp::string* b) noexcept {
    return a->size() == b->size() && std::memcmp(a->data(), b->data(), a->size()) == 0;
}
void fresh_string_print(const scpp::string* src) { std::cout.write(src->data(), src->size()); }
void fresh_string_drop(scpp::string* src) noexcept { src->~string(); }
void fresh_print(int64_t n) { std::cout << n; }
void fresh_bytes(const char* p, int64_t length) { std::cout.write(p, length); }
int64_t fresh_remainder(int64_t a, int64_t b) { return scpp::int64_remainder(a,b); }
int64_t fresh_shift_left(int64_t a, int64_t b) { return scpp::int64_shift_left(a,b); }
int64_t fresh_shift_right(int64_t a, int64_t b) { return scpp::int64_shift_right(a,b); }
double fresh_float_divide(double a, double b) { return scpp::float64_divide(a,b); }
int64_t fresh_divide(int64_t a, int64_t b) { return scpp::int64_divide(a,b); }
}
