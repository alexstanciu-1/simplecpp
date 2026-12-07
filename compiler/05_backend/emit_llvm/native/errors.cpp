#include "../../native/errors.hpp"
#include <new>

static_assert(sizeof(scpp::exception) == 2 * sizeof(void*) && alignof(scpp::exception) <= alignof(void*));
static_assert(sizeof(scpp::result_int64) == sizeof(void*) && alignof(scpp::result_int64) <= alignof(void*));
static_assert(sizeof(scpp_ir::pending) == sizeof(void*) && alignof(scpp_ir::pending) <= alignof(void*));

extern "C" {
void scpp_exception_init(void* p) { new(p) scpp::exception(); }
void scpp_exception_drop(scpp::exception* p) { p->~exception(); }
void scpp_exception_assign(scpp::exception* p, const scpp::exception* other) { *p = *other; }
void scpp_result_int64_init(void* p) { new(p) scpp::result_int64(); }
void scpp_result_int64_drop(scpp::result_int64* p) { p->~result_int64(); }
void scpp_result_int64_assign(scpp::result_int64* p, const scpp::result_int64* other) { *p = *other; }
void scpp_error_make(scpp::exception* out, const scpp::string* msg, const scpp::string* file, scpp::int64 line, const scpp::string* ancestry) { *out = scpp_ir::make_error(*msg, *file, line, *ancestry); }
scpp::int64 scpp_error_same(const scpp::exception* a, const scpp::exception* b) { return a->same_identity(*b); }
void scpp_error_throw(const scpp::exception* e) { scpp::throw_exception(*e); }
void scpp_error_file(const scpp::exception* e, void* dst) { new(dst) scpp::string(e->get_file()); }
scpp::int64 scpp_error_line(const scpp::exception* e) { return e->get_line(); }
scpp::int64 scpp_error_present(const scpp::exception* e) { return e->has_error(); }
void scpp_error_message(const scpp::exception* e, void* dst) { new(dst) scpp::string(e->get_message()); }
void scpp_result_success(scpp::result_int64* dst, scpp::int64 value) { *dst = scpp::result_int64(value); }
void scpp_result_failure(scpp::result_int64* dst, const scpp::exception* e) { *dst = scpp::result_int64(*e); }
scpp::int64 scpp_result_present(const scpp::result_int64* src) { return src->has_value(); }
scpp::int64 scpp_result_payload(const scpp::result_int64* src) { return src->value(); }
void scpp_result_error(scpp::exception* dst, const scpp::result_int64* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
}

#include <cxxabi.h>
extern "C" {
void scpp_pending_init(void* p) { new(p) scpp_ir::pending(); }
void scpp_pending_drop(scpp_ir::pending* p) { using scpp_ir::pending; p->~pending(); }
void scpp_pending_capture(scpp_ir::pending* p, void* object) noexcept {
    __cxxabiv1::__cxa_begin_catch(object);
    *p = std::current_exception();
    __cxxabiv1::__cxa_end_catch();
}
scpp::int64 scpp_pending_matches(const scpp_ir::pending* p, const scpp::string* type, scpp::exception* binding) { return scpp_ir::matches(*p, *type, *binding); }
void scpp_pending_rethrow(const scpp_ir::pending* p) { std::rethrow_exception(*p); }
}
