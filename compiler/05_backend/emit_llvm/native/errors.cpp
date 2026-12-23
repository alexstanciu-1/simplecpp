#include "../../native/errors.hpp"
#include <new>

static_assert(sizeof(scpp::result_int64) == sizeof(void*) && alignof(scpp::result_int64) <= alignof(void*));
static_assert(sizeof(scpp::result_float64) == sizeof(void*) && alignof(scpp::result_float64) <= alignof(void*));
static_assert(sizeof(scpp::result_or_false_float64) == sizeof(void*) && alignof(scpp::result_or_false_float64) <= alignof(void*));
static_assert(sizeof(scpp::result_string) == sizeof(void*) && alignof(scpp::result_string) <= alignof(void*));
static_assert(sizeof(scpp::result_or_false_string) == sizeof(void*) && alignof(scpp::result_or_false_string) <= alignof(void*));
static_assert(sizeof(scpp::result_vector_string) == sizeof(void*) && alignof(scpp::result_vector_string) <= alignof(void*));

#include "nullable_string.inc"
#include "exception.inc"

extern "C" {
#include "scalar_results.inc"
#include "result_or_false_string.inc"
static_assert(sizeof(scpp::nullable_vector_string) == sizeof(void*) && alignof(scpp::nullable_vector_string) <= alignof(void*));
void scpp_nullable_vector_string_init(void* p) { new(p) scpp::nullable_vector_string(); }
void scpp_nullable_vector_string_drop(scpp::nullable_vector_string* src) { src->~nullable_vector_string(); }
void scpp_nullable_vector_string_assign(scpp::nullable_vector_string* dst, const scpp::nullable_vector_string* src) { *dst = *src; }
scpp::int64 scpp_nullable_vector_string_present(const scpp::nullable_vector_string* src) { return src->has_value(); }
void scpp_nullable_vector_string_copy_payload(scpp::vector_string* dst, const scpp::nullable_vector_string* src) { *dst = src->value(); }
void scpp_result_vector_string_init(void* p) { new(p) scpp::result_vector_string(); }
void scpp_result_vector_string_drop(scpp::result_vector_string* p) { p->~result_vector_string(); }
void scpp_result_vector_string_assign(scpp::result_vector_string* dst, const scpp::result_vector_string* src) { *dst = *src; }
void scpp_result_vector_string_failure(scpp::result_vector_string* dst, const scpp::exception* src) { *dst = scpp::result_vector_string(*src); }
scpp::int64 scpp_result_vector_string_present(const scpp::result_vector_string* src) { return src->has_value(); }
void scpp_result_vector_string_copy_payload(scpp::vector_string* dst, const scpp::result_vector_string* src) { *dst = src->value(); }
void scpp_result_vector_string_error(scpp::exception* dst, const scpp::result_vector_string* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
}

#include "pending.inc"

#include "boxed_results.inc"
