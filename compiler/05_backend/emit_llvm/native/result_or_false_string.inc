void scpp_result_or_false_string_init(void* p) { new(p) scpp::result_or_false_string(); }
void scpp_result_or_false_string_drop(scpp::result_or_false_string* p) { p->~result_or_false_string(); }
scpp::int64 scpp_result_or_false_string_present(const scpp::result_or_false_string* src) { return src->has_value(); }
void scpp_result_or_false_string_copy_payload(scpp::string* dst, const scpp::result_or_false_string* src) { *dst = src->value(); }
void scpp_result_or_false_string_assign(scpp::result_or_false_string* dst, const scpp::result_or_false_string* src) { *dst = *src; }
