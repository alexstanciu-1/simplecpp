// Scalar error and sentinel operations shared with the installed runtime.
static_assert(sizeof(scpp::result_bool_t) == sizeof(void*) && alignof(scpp::result_bool_t) <= alignof(void*));
void scpp_result_bool_t_init(void* p) { new(p) scpp::result_bool_t(); }
void scpp_result_bool_t_drop(scpp::result_bool_t* p) { p->~result_bool_t(); }
void scpp_result_bool_t_assign(scpp::result_bool_t* dst, const scpp::result_bool_t* src) { *dst = *src; }
void scpp_result_bool_t_failure(scpp::result_bool_t* dst, const scpp::exception* error) { *dst = scpp::result_bool_t(*error); }
scpp::int64 scpp_result_bool_t_present(const scpp::result_bool_t* src) { return src->has_value(); }
void scpp_result_bool_t_copy_payload(scpp::int64* dst, const scpp::result_bool_t* src) { *dst = src->value(); }
void scpp_result_bool_t_error(scpp::exception* dst, const scpp::result_bool_t* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
void scpp_result_float64_drop(scpp::result_float64* p) { p->~result_float64(); }
void scpp_result_float64_assign(scpp::result_float64* dst, const scpp::result_float64* src) { *dst = *src; }
scpp::int64 scpp_result_float64_present(const scpp::result_float64* src) { return src->has_value(); }
void scpp_result_float64_copy_payload(scpp::float64* dst, const scpp::result_float64* src) { *dst = src->value(); }
void scpp_result_float64_failure(scpp::result_float64* dst, const scpp::exception* error) { *dst = scpp::result_float64(*error); }
void scpp_result_float64_error(scpp::exception* dst, const scpp::result_float64* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
void scpp_result_or_false_float64_drop(scpp::result_or_false_float64* p) { p->~result_or_false_float64(); }
void scpp_result_or_false_float64_assign(scpp::result_or_false_float64* dst, const scpp::result_or_false_float64* src) { *dst = *src; }
scpp::int64 scpp_result_or_false_float64_present(const scpp::result_or_false_float64* src) { return src->has_value(); }
void scpp_result_or_false_float64_copy_payload(scpp::float64* dst, const scpp::result_or_false_float64* src) { *dst = src->value(); }
static_assert(sizeof(scpp::result_or_bool_string) == sizeof(void*) && alignof(scpp::result_or_bool_string) <= alignof(void*));
void scpp_result_or_bool_string_drop(scpp::result_or_bool_string* src) { src->~result_or_bool_string(); }
void scpp_result_or_bool_string_assign(scpp::result_or_bool_string* dst, const scpp::result_or_bool_string* src) { *dst = *src; }
scpp::int64 scpp_result_or_bool_string_present(const scpp::result_or_bool_string* src) { return src->has_value(); }
void scpp_result_or_bool_string_copy_payload(scpp::string* dst, const scpp::result_or_bool_string* src) { *dst = src->value(); }
void scpp_result_string_success(scpp::result_string* dst, const scpp::string* value) { *dst = scpp::result_string(*value); }
void scpp_result_string_failure(scpp::result_string* dst, const scpp::exception* error) { *dst = scpp::result_string(*error); }
void scpp_result_string_assign(scpp::result_string* dst, const scpp::result_string* src) { *dst = *src; }
void scpp_result_string_init(void* p) { new(p) scpp::result_string(); }
void scpp_result_string_drop(scpp::result_string* p) { p->~result_string(); }
scpp::int64 scpp_result_string_present(const scpp::result_string* src) { return src->has_value(); }
void scpp_result_string_copy_payload(scpp::string* dst, const scpp::result_string* src) { *dst = src->value(); }
void scpp_result_string_error(scpp::exception* dst, const scpp::result_string* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
void scpp_result_int64_init(void* p) { new(p) scpp::result_int64(); }
void scpp_result_int64_drop(scpp::result_int64* p) { p->~result_int64(); }
void scpp_result_int64_assign(scpp::result_int64* p, const scpp::result_int64* other) { *p = *other; }
void scpp_result_success(scpp::result_int64* dst, scpp::int64 value) { *dst = scpp::result_int64(value); }
void scpp_result_failure(scpp::result_int64* dst, const scpp::exception* e) { *dst = scpp::result_int64(*e); }
scpp::int64 scpp_result_int64_present(const scpp::result_int64* src) { return src->has_value(); }
scpp::int64 scpp_result_payload(const scpp::result_int64* src) { return src->value(); }
void scpp_result_int64_copy_payload(scpp::int64* dst, const scpp::result_int64* src) { *dst = src->value(); }
void scpp_result_int64_error(scpp::exception* dst, const scpp::result_int64* src) { *dst = src->has_value() ? scpp::exception{} : src->error(); }
