#include <exception>
#include <new>
#include <cxxabi.h>
extern "C" {
void scpp_pending_init(void* p) { new(p) std::exception_ptr(); }
void scpp_pending_drop(std::exception_ptr* p) { using std::exception_ptr; p->~exception_ptr(); }
void scpp_pending_capture(std::exception_ptr* p, void* object) noexcept {
    __cxxabiv1::__cxa_begin_catch(object);
    *p = std::current_exception();
    __cxxabiv1::__cxa_end_catch();
}
void scpp_pending_rethrow(const std::exception_ptr* p) { std::rethrow_exception(*p); }
}
