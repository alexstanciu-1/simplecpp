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
void scpp_result_or_false_string_init(void* p) { new(p) scpp::result_or_false_string(); }
void scpp_result_or_false_string_drop(scpp::result_or_false_string* p) { p->~result_or_false_string(); }
scpp::int64 scpp_result_or_false_string_present(const scpp::result_or_false_string* src) { return src->has_value(); }
void scpp_result_or_false_string_copy_payload(scpp::string* dst, const scpp::result_or_false_string* src) { *dst = src->value(); }
void scpp_result_or_false_string_assign(scpp::result_or_false_string* dst, const scpp::result_or_false_string* src) { *dst = *src; }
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

#if __has_include(<scpp/json/decode.hpp>)
#include <scpp/dynamic.hpp>
static_assert(sizeof(scpp::result_dynamic) == sizeof(void*) && alignof(scpp::result_dynamic) <= alignof(void*));
extern "C" {
void scpp_result_dynamic_init(void* p) { new(p) scpp::result_dynamic(); }
void scpp_result_dynamic_assign(scpp::result_dynamic* dst, const scpp::result_dynamic* src) { *dst = *src; }
void scpp_result_dynamic_drop(scpp::result_dynamic* p) { p->~result_dynamic(); }
scpp::int64 scpp_result_dynamic_present(const scpp::result_dynamic* src) { return src->has_value(); }
void scpp_result_dynamic_copy_payload(scpp::dynamic* dst, const scpp::result_dynamic* src) { *dst = src->value(); }
void scpp_result_dynamic_error(scpp::exception* dst, const scpp::result_dynamic* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
}
#endif

#if __has_include(<scpp/json/decode_mixed.hpp>) || __has_include(<scpp/curl/getinfo.hpp>)
#include <scpp/mixed.hpp>
static_assert(sizeof(scpp::result_mixed) == sizeof(void*) && alignof(scpp::result_mixed) <= alignof(void*));
extern "C" {
void scpp_result_mixed_init(void* p) { new(p) scpp::result_mixed(); }
void scpp_result_mixed_assign(scpp::result_mixed* dst, const scpp::result_mixed* src) { *dst = *src; }
void scpp_result_mixed_drop(scpp::result_mixed* p) { p->~result_mixed(); }
scpp::int64 scpp_result_mixed_present(const scpp::result_mixed* src) { return src->has_value(); }
void scpp_result_mixed_copy_payload(scpp::mixed* dst, const scpp::result_mixed* src) { *dst = src->value(); }
void scpp_result_mixed_error(scpp::exception* dst, const scpp::result_mixed* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
}
#endif
