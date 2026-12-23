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
