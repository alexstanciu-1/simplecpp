static_assert(sizeof(scpp::nullable_string) == sizeof(void*) && alignof(scpp::nullable_string) <= alignof(void*));

extern "C" {
void scpp_nullable_string_acquire(void* out, const scpp::nullable_string* src) { new(out) scpp::nullable_string(*src); }
void scpp_nullable_string_init(void* p) { new(p) scpp::nullable_string(); }
scpp::int64 scpp_nullable_string_present(const scpp::nullable_string* src) { return src->has_value(); }
void scpp_nullable_string_copy_payload(scpp::string* dst, const scpp::nullable_string* src) { *dst = src->value(); }
void scpp_nullable_string_drop(scpp::nullable_string* dst) { dst->~nullable_string(); }
void scpp_nullable_string_move_replace(scpp::nullable_string* dst, scpp::nullable_string* src) noexcept {
    *dst = static_cast<scpp::nullable_string&&>(*src);
}
void scpp_nullable_string_clear(scpp::nullable_string* dst) { dst->reset(); }
void scpp_nullable_string_wrap(scpp::nullable_string* dst, const scpp::string* src) { *dst = scpp::nullable_string(*src); }
void scpp_nullable_string_assign(scpp::nullable_string* dst, const scpp::nullable_string* src) { *dst = *src; }
}
