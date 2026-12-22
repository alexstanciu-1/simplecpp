extern "C" void scpp_string_bytes(void* slot, const char* bytes, int64_t size) {
    new (slot) scpp::string{bytes, size};
}

extern "C" void scpp_string_drop(scpp::string* value) noexcept {
    value->~string();
}

extern "C" void scpp_string_copy(void* slot, const scpp::string* value) {
    new (slot) scpp::string(*value);
}

extern "C" void scpp_string_move_construct(void* slot, scpp::string* temporary) noexcept {
    new (slot) scpp::string(static_cast<scpp::string&&>(*temporary));
}

extern "C" void scpp_string_assign_bytes(scpp::string* target, const char* bytes, int64_t size) {
    *target = scpp::string(bytes, size);
}
extern "C" void scpp_string_replace(scpp::string* target, const scpp::string* value) {
    *target = *value;
}

extern "C" void scpp_string_append_literal(scpp::string* dst, const char* bytes, int64_t n) {
    scpp::detail::append_literal(*dst, bytes, n);
}
extern "C" void scpp_string_join_bytes(void* slot, const char* a, int64_t n, const char* b, int64_t m) {
    ::new (slot) scpp::string(scpp::detail::join_bytes(a,n,b,m));
}
extern "C" void scpp_string_append(scpp::string* target, const scpp::string* value) {
    target->append(*value);
}

extern "C" const char* scpp_string_data(const scpp::string* value) noexcept {
    return value->data();
}

extern "C" int64_t scpp_string_size(const scpp::string* value) noexcept {
    return value->size();
}

extern "C" int64_t scpp_string_compare(const scpp::string* left, const scpp::string* right) noexcept {
    return scpp::str::compare_bytes(*left, *right, false);
}

extern "C" void scpp_string_move(scpp::string* target, scpp::string* temporary) noexcept {
    *target = static_cast<scpp::string&&>(*temporary);
}

extern "C" void scpp_string_default_field(void* slot) noexcept { new (slot) scpp::string(); }
extern "C" void scpp_string_destroy_field(scpp::string* slot) noexcept { slot->~string(); }

// The generated string header supplies each checked byte binding independently.
#ifdef SCPP_STRING_INDEX_READ_MEMBER
extern "C" int64_t scpp_string_at(const scpp::string* value, int64_t index) {
    return value->SCPP_STRING_INDEX_READ_MEMBER(index);
}
#endif

#ifdef SCPP_STRING_INDEX_WRITE_MEMBER
extern "C" void scpp_string_set(scpp::string* value, int64_t index, int64_t byte) {
    value->SCPP_STRING_INDEX_WRITE_MEMBER(index, static_cast<uint8_t>(byte));
}
#endif
extern "C" void scpp_member_reset_string(scpp::string* slot) noexcept { *slot = scpp::string{}; }
