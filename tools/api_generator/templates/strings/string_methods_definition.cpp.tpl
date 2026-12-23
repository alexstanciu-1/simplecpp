@n@::@n@(const char* bytes) {
    if (!bytes) throw std::invalid_argument("null_string_pointer");
    detail::string_access::init(*this, bytes);
}
@n@::@n@(const char* bytes, @count@ count) {
    if (!bytes) throw std::invalid_argument("null_string_pointer");
    detail::string_access::init(*this, {bytes, detail::byte_count(count)});
}
@n@::@n@(const char* a, __SIZE_TYPE__ n, const char* b, __SIZE_TYPE__ m) {
    sdk_text_join(slot_,a,n,b,m);
}
bool @n@::is_inline() const noexcept {
    return scpp_text_provider::is_inline(slot_);
}
@count@ @n@::size() const { return sdk_text_size(slot_); }
bool_t @n@::empty() const noexcept { return size() == 0; }
const char* @n@::data() const noexcept { return sdk_text_data(slot_); }
void @n@::append(const @n@& other) {
    if (other.size() >= __INT64_MAX__ - size()) throw std::length_error("string length");
    sdk_text_append_all(other.slot_, slot_);
}
void detail::append_literal(@n@& dst, const char* bytes, @count@ count) {
    detail::string_access::append(dst, bytes, count);
}
@n@ detail::join_bytes(const char* a, @count@ n, const char* b, @count@ m) {
    const auto left = detail::byte_count(n);
    const auto right = detail::byte_count(m);
    if ((!a && left) || (!b && right)) throw std::invalid_argument("null_string_pointer");
    if (m >= __INT64_MAX__ - n) throw std::length_error("string length");
    return detail::string_access::join(a,left,b,right);
}
void @n@::clear() noexcept { sdk_text_clear(slot_); }
