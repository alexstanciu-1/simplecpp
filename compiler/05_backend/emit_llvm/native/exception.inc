// Exception lifetime and matching shared by ordinary LLVM builds and the standalone collection SDK.
static_assert(sizeof(scpp::exception) == 2 * sizeof(void*) && alignof(scpp::exception) <= alignof(void*));
static_assert(sizeof(scpp_ir::pending) == sizeof(void*) && alignof(scpp_ir::pending) <= alignof(void*));

extern "C" {
void scpp_exception_acquire(void* out, const scpp::exception* src) { new(out) scpp::exception(*src); }
void scpp_exception_move_replace(scpp::exception* dst, scpp::exception* src) noexcept {
    *dst = static_cast<scpp::exception&&>(*src);
}

void scpp_exception_init(void* p) { new(p) scpp::exception(); }
void scpp_exception_drop(scpp::exception* p) { p->~exception(); }
void scpp_exception_assign(scpp::exception* p, const scpp::exception* other) { *p = *other; }
void scpp_make_field_error(scpp::exception* out, const scpp::string* msg, const scpp::string* file, scpp::int64 line,
                           const scpp::string* ancestry, const char* layout, __SIZE_TYPE__ bytes) {
    *out = scpp_ir::make_field_error(*msg, *file, line, *ancestry, layout, bytes);
}
void scpp_make_managed_field_error(scpp::exception* out, const scpp::string* msg, const scpp::string* file, scpp::int64 line,
                                   const scpp::string* ancestry, const char* layout, __SIZE_TYPE__ bytes,
                                   scpp_ir::init_error_fields init, scpp_ir::drop_error_fields drop) {
    *out = scpp_ir::make_field_error(*msg, *file, line, *ancestry, layout, bytes, init, drop);
}
void* scpp_exception_fields(const scpp::exception* value, const char* layout) { return scpp_ir::exception_fields(*value, layout); }
void scpp_error_observe(scpp::application_control** out, const scpp::exception* src) noexcept {
    scpp_ir::observe_error(*out, *src);
}
void scpp_error_lock(scpp::exception* out, scpp::application_control* const* src) {
    *out = scpp_ir::lock_error(*src);
}
void scpp_error_make(scpp::exception* out, const scpp::string* msg, const scpp::string* file, scpp::int64 line, const scpp::string* ancestry) { *out = scpp_ir::make_error(*msg, *file, line, *ancestry); }
scpp::int64 scpp_error_same(const scpp::exception* a, const scpp::exception* b) { return a->same_identity(*b); }
scpp::int64 scpp_error_owner_same(const scpp::exception* a, const scpp::exception* b) { return a->ptr == b->ptr; }
void scpp_error_throw(const scpp::exception* e) { scpp::throw_exception(*e); }
void scpp_error_file(const scpp::exception* e, void* dst) { new(dst) scpp::string(e->get_file()); }
scpp::int64 scpp_error_line(const scpp::exception* e) { return e->get_line(); }
scpp::int64 scpp_error_present(const scpp::exception* e) { return e->has_error(); }
void scpp_error_message(const scpp::exception* e, void* dst) { new(dst) scpp::string(e->get_message()); }
}

extern "C" scpp::int64 scpp_pending_matches(const scpp_ir::pending* p, const scpp::string* type, scpp::exception* binding) { return scpp_ir::matches(*p, *type, *binding); }
