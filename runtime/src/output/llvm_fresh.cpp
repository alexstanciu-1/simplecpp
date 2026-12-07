#include <scpp/owner_access.hpp>
#include <scpp/exception.hpp>
#include <scpp/php/parse_decimal_int64.hpp>
#include <scpp/arithmetic.hpp>
#include <scpp/conversions.hpp>
#include <scpp/string/type.hpp>
#include <cstring>
#include <exception>
#include <functional>
#include <iostream>
#include <new>
#include <stdexcept>

namespace {
using Control = scpp::application_control;
using Destroy = void (*)(void*, int64_t);
struct alignas(8) Cell final : Control {
    Destroy destroy;
    bool complete;
    static const lifecycle callbacks;
    Cell(Destroy d, bool ready, const lifecycle& operations = callbacks) : Control(operations), destroy(d), complete(ready) {}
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

// A polymorphic allocation carries its concrete ancestry before the fixed cell.
using VirtualMethod = void (*)();
struct InterfaceTable;
struct InterfaceEntry { const void* tag; const InterfaceTable* table; };
struct InterfaceTable { const InterfaceEntry* entries; void (*const* methods)(); };
struct Dispatch { const VirtualMethod* methods; const InterfaceEntry* views; };
struct alignas(Cell) TypePrefix { const char* family; const Dispatch* dispatch; };
TypePrefix* type_prefix(Cell* cell) noexcept { return reinterpret_cast<TypePrefix*>(cell) - 1; }
const Control::lifecycle typed_callbacks{
    [](Control* control) noexcept { Cell::callbacks.destroy(control); },
    [](Control* control) noexcept { ::operator delete(type_prefix(static_cast<Cell*>(control))); }
};

// Only application exceptions carry this prefix. Weak references retain the allocation
// after the application fields and the native Exception view have been destroyed.
struct ErrorPrefix final : scpp::exception_payload {
    const char* family;
    ErrorPrefix(const char* keys, scpp::string message, int64_t line, scpp::string path)
        : exception_payload(std::move(message), line, std::move(path)), family(keys) {}
};
static_assert(alignof(ErrorPrefix) >= alignof(Cell));
ErrorPrefix* error_prefix(Cell* cell) noexcept {
    return reinterpret_cast<ErrorPrefix*>(reinterpret_cast<unsigned char*>(cell) - sizeof(ErrorPrefix));
}
const Control::lifecycle error_callbacks{
    [](Control* control) noexcept {
        Cell::callbacks.destroy(control);
        error_prefix(static_cast<Cell*>(control))->~ErrorPrefix();
    },
    [](Control* control) noexcept { ::operator delete(error_prefix(static_cast<Cell*>(control))); }
};

}

extern "C" {
[[noreturn]] void fresh_coalesce_empty() { throw std::domain_error("coalesce_selected_branch_has_no_usable_value_domain"); }
Cell* fresh_alloc(int64_t bytes, Destroy destroy, int64_t ready) {
    return new (::operator new(sizeof(Cell) + bytes)) Cell(destroy, ready);
}
Cell* fresh_typed_alloc(int64_t bytes, Destroy destroy, int64_t ready, const Dispatch* dispatch, const char* family) {
    auto* prefix = new (::operator new(sizeof(TypePrefix) + sizeof(Cell) + bytes)) TypePrefix{family, dispatch};
    return new (prefix + 1) Cell(destroy, ready, typed_callbacks);
}
VirtualMethod fresh_virtual_method(Cell* owner, int64_t slot) noexcept { return type_prefix(owner)->dispatch->methods[slot]; }
int64_t fresh_record_test(Cell* owner, const char* key) noexcept {
    if (!owner || !key) return owner != nullptr;
    if (owner->ops == &typed_callbacks) return std::strstr(type_prefix(owner)->family, key) != nullptr;
    if (owner->ops == &error_callbacks) return std::strstr(error_prefix(owner)->family, key) != nullptr;
    return false;
}
Cell* fresh_record_cast(Cell* owner, const char* key, int64_t acquire) {
    if (!fresh_record_test(owner, key)) scpp::throw_invalid_object_cast();
    if (acquire) owner->retain_strong();
    return owner;
}
Cell* fresh_exception_alloc(int64_t bytes, Destroy destroy, int64_t ready, const char* family, int64_t line, const char* file, int64_t size) {
    scpp::string path(file, size);
    scpp::string message("Exception", 9);
    auto* storage = static_cast<unsigned char*>(::operator new(sizeof(ErrorPrefix) + sizeof(Cell) + bytes));
    try {
        new (storage) ErrorPrefix(family, std::move(message), line, std::move(path));
    } catch (...) {
        ::operator delete(storage);
        throw;
    }
    return new (storage + sizeof(ErrorPrefix)) Cell(destroy, ready, error_callbacks);
}
Cell* fresh_exception_match(const scpp::exception* source, const char* key) noexcept {
    auto* prefix = dynamic_cast<const ErrorPrefix*>(source->view);
    if (!prefix || !std::strstr(prefix->family, key)) return nullptr;
    source->ptr->retain_strong();
    return static_cast<Cell*>(source->ptr);
}
void fresh_exception_adopt(void* dst, Cell* owner) noexcept {
    auto* view = new (dst) scpp::exception();
    view->ptr = owner;
    if (owner) view->view = error_prefix(owner);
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
struct InterfaceView { Cell* owner; const InterfaceTable* table; };
static_assert(sizeof(InterfaceView) == 16 && alignof(InterfaceView) == 8);
using CallableTarget = void (*)();
static_assert(sizeof(CallableTarget) == 8);
void fresh_callable_init(void* dst, CallableTarget target) noexcept { new (dst) CallableTarget(target); }
void fresh_callable_default(void* dst) noexcept { fresh_callable_init(dst, nullptr); }
void fresh_callable_copy(void* dst, const CallableTarget* src) noexcept { fresh_callable_init(dst, *src); }
void fresh_callable_drop(CallableTarget* src) noexcept { src->~CallableTarget(); }
void fresh_callable_return(void* dst, CallableTarget* src) noexcept { fresh_callable_copy(dst, src); fresh_callable_drop(src); }
void fresh_callable_replace(CallableTarget* dst, CallableTarget* src) noexcept { std::swap(*dst, *src); }
bool fresh_callable_present(const CallableTarget* src) noexcept { return *src != nullptr; }
CallableTarget fresh_callable_require(const CallableTarget* src) {
    if (!*src) throw std::bad_function_call();
    return *src;
}

void fresh_interface_default(void* dst) noexcept { new (dst) InterfaceView{}; }
void fresh_interface_init(void* dst, Cell* owner, const InterfaceTable* table) noexcept { new (dst) InterfaceView{owner, table}; }
void fresh_interface_copy(void* dst, const InterfaceView* src) noexcept { fresh_retain(src->owner); new (dst) InterfaceView(*src); }
void fresh_interface_drop(InterfaceView* view) noexcept { fresh_drop(&view->owner); view->~InterfaceView(); }
void fresh_interface_return(void* dst, InterfaceView* src) noexcept { new (dst) InterfaceView(*src); src->~InterfaceView(); }
void fresh_interface_replace(InterfaceView* dst, InterfaceView* src) noexcept { std::swap(*dst, *src); }
bool fresh_interface_present(const InterfaceView* view) noexcept { return view->owner != nullptr; }
void* fresh_interface_require(const InterfaceView* src) { return fresh_require(src->owner); }
auto fresh_interface_method(const InterfaceView* src, int64_t slot) noexcept -> void (*)() { return src->table->methods[slot]; }
void fresh_weak_drop(Cell** slot) noexcept { if (*slot) (*slot)->release_weak(); }
void fresh_weak_retain(Cell* c) noexcept { if (c) c->retain_weak(); }
Cell* fresh_weak(Cell* c) noexcept { fresh_weak_retain(c); return c; }
Cell* fresh_lock(Cell* c) noexcept {
    if (!c || !c->count) return nullptr;
    c->retain_strong();
    return c;
}
bool fresh_present(Cell* c) noexcept { return c && c->count; }
// A weak interface keeps the immutable dispatch table beside its weak control reference.
void fresh_weak_interface_default(void* dst) noexcept { fresh_interface_default(dst); }
void fresh_weak_interface_copy(void* dst, const InterfaceView* src) noexcept {
    fresh_weak_retain(src->owner);
    new (dst) InterfaceView(*src);
}
void fresh_weak_interface_from_view(void* dst, const InterfaceView* src) noexcept { fresh_weak_interface_copy(dst, src); }
void fresh_weak_interface_drop(InterfaceView* view) noexcept { fresh_weak_drop(&view->owner); view->~InterfaceView(); }
void fresh_weak_interface_return(void* dst, InterfaceView* src) noexcept { fresh_interface_return(dst, src); }
void fresh_weak_interface_replace(InterfaceView* dst, InterfaceView* src) noexcept { fresh_interface_replace(dst, src); }
bool fresh_weak_interface_empty(const InterfaceView* src) noexcept { return !src->owner; }
bool fresh_weak_interface_present(const InterfaceView* src) noexcept { return fresh_present(src->owner); }
void fresh_weak_interface_lock(void* dst, const InterfaceView* src) noexcept {
    Cell* owner = fresh_lock(src->owner);
    fresh_interface_init(dst, owner, owner ? src->table : nullptr);
}
static const InterfaceTable* find_interface(const InterfaceEntry* entries, const void* tag) noexcept {
    for (auto* entry = entries; entry && entry->tag; ++entry)
        if (entry->tag == tag) return entry->table;
    return nullptr;
}
static const InterfaceTable* record_table(Cell* owner, const void* tag) noexcept {
    return owner && owner->ops == &typed_callbacks ? find_interface(type_prefix(owner)->dispatch->views, tag) : nullptr;
}
static const InterfaceTable* interface_table(const InterfaceView* view, const void* tag) noexcept {
    return view->owner ? find_interface(view->table->entries, tag) : nullptr;
}
// Implicit conversions transfer the source owner. Checked casts borrow it and acquire on success.
void fresh_record_interface(void* dst, Cell* owner, const void* tag) noexcept {
    auto* table = record_table(owner, tag);
    if (owner && !table) std::terminate();
    fresh_interface_init(dst, owner, table);
}
int64_t fresh_record_supports_interface(Cell* owner, const void* tag) noexcept {
    return record_table(owner, tag) != nullptr;
}
void fresh_record_select_interface(void* dst, Cell* owner, const void* tag, int64_t required, int64_t acquire) {
    auto* table = record_table(owner, tag);
    if (!table && (owner || required)) scpp::throw_invalid_object_cast();
    if (acquire) fresh_retain(owner);
    fresh_interface_init(dst, owner, table);
}
int64_t fresh_interface_supports(const InterfaceView* view, const void* tag) noexcept {
    return interface_table(view, tag) != nullptr;
}
void fresh_interface_select(void* dst, const InterfaceView* view, const void* tag, int64_t required, int64_t acquire) {
    auto* table = interface_table(view, tag);
    if (!table && (view->owner || required)) scpp::throw_invalid_object_cast();
    if (acquire) fresh_retain(view->owner);
    fresh_interface_init(dst, view->owner, table);
}
int64_t fresh_interface_test(const InterfaceView* view, const char* key) noexcept { return fresh_record_test(view->owner, key); }
Cell* fresh_interface_cast(const InterfaceView* view, const char* key, int64_t acquire) { return fresh_record_cast(view->owner, key, acquire); }
bool fresh_interface_equal(const InterfaceView* a, const InterfaceView* b) noexcept { return a->owner == b->owner; }
static_assert(sizeof(scpp::string) == 24 && alignof(scpp::string) <= 8);
static_assert(sizeof(scpp::exception) == 16 && alignof(scpp::exception) == 8);
// A finally region can hold either a language exception or a native runtime failure.
using Pending = std::exception_ptr;
static_assert(sizeof(Pending) == 8 && alignof(Pending) <= 8);
void fresh_pending_default(void* dst) noexcept { new (dst) Pending(); }
void fresh_pending_capture(Pending* dst) noexcept { *dst = std::current_exception(); }
void fresh_pending_replay(const Pending* src) { if (*src) std::rethrow_exception(*src); }
void fresh_pending_drop(Pending* src) noexcept { src->~Pending(); }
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
int64_t fresh_parse_decimal_int64(const scpp::string* src) { return scpp::php::parse_decimal_int64(*src); }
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
int64_t fresh_string_order(const scpp::string* a, const scpp::string* b) noexcept {
    return (*a > *b) - (*a < *b);
}
bool fresh_string_truth(const scpp::string* value) noexcept {
    return value->size() != 0 && (value->size() != 1 || value->data()[0] != '0');
}
bool fresh_string_equal(const scpp::string* a, const scpp::string* b) noexcept {
    return a->size() == b->size() && std::memcmp(a->data(), b->data(), a->size()) == 0;
}
bool fresh_string_equal_bytes(const scpp::string* value, const char* bytes, int64_t size) noexcept {
    return value->size() == size && (!size || std::memcmp(value->data(), bytes, size) == 0);
}
uint8_t fresh_string_byte_at(const scpp::string* value, int64_t key) { return value->byte_at(key); }
void fresh_string_set_byte(scpp::string* value, int64_t key, uint8_t byte) { value->set_byte(key, byte); }
void fresh_string_print(const scpp::string* src) { std::cout.write(src->data(), src->size()); }
void fresh_string_drop(scpp::string* src) noexcept { src->~string(); }
void fresh_print(int64_t n) { std::cout << n; }
void fresh_bytes(const char* p, int64_t length) { std::cout.write(p, length); }
int64_t fresh_remainder(int64_t a, int64_t b) { return scpp::int64_remainder(a,b); }
int64_t fresh_shift_left(int64_t a, int64_t b) { return scpp::int64_shift_left(a,b); }
int64_t fresh_shift_right(int64_t a, int64_t b) { return scpp::int64_shift_right(a,b); }
int64_t fresh_checked_float64_to_int64(double value) { return scpp::checked_float64_to_int64(value); }
uint8_t fresh_checked_int64_to_uint8(int64_t value) { return scpp::checked_int64_to_uint8(value); }
uint32_t fresh_checked_int64_to_uint32(int64_t value) { return scpp::checked_int64_to_uint32(value); }
double fresh_float_divide(double a, double b) { return scpp::float64_divide(a,b); }
int64_t fresh_divide(int64_t a, int64_t b) { return scpp::int64_divide(a,b); }
}
