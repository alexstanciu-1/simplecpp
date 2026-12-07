#include <cstddef>
#include <new>
extern "C" void* __real__Znwm(std::size_t);
extern "C" void __real_experiment_append_move(void*, void*, const void*);
static bool inject;
extern "C" void* __wrap__Znwm(std::size_t n) {
    if (inject) { inject=false; throw std::bad_alloc(); }
    return __real__Znwm(n);
}
extern "C" void __wrap_experiment_append_move(void* dest, void* src, const void* layout) {
    inject=true;
    __real_experiment_append_move(dest,src,layout);
    inject=false;
}
