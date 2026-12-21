@n@::@n@(const char* bytes) {
    if (!bytes) throw std::invalid_argument("null_string_pointer");
    detail::string_access::init(*this, bytes);
}
@n@::@n@(const char* bytes, @count@ count) {
    if (!bytes) throw std::invalid_argument("null_string_pointer");
    detail::string_access::init(*this, {bytes, detail::byte_count(count)});
}
@count@ @n@::size() const { return detail::checked_integer_cast<@count@>(detail::string_access::read(*this).size()); }
bool_t @n@::empty() const noexcept { return detail::string_access::read(*this).empty(); }
const char* @n@::data() const noexcept { return detail::string_access::read(*this).data(); }
void @n@::append(const @n@& other) {
    const auto suffix = detail::string_access::read(other);
    append_span(suffix.data(), static_cast<@count@>(suffix.size()));
}
void @n@::append_span(const char* bytes, @count@ count) {
    const std::string_view suffix{bytes, detail::byte_count(count)};
    if (!is_inline()) {
        rep_.large.ptr->bytes.append(suffix);
    } else if (suffix.size() <= inline_capacity - rep_.small.tag) {
        const auto length = rep_.small.tag;
        suffix.copy(rep_.small.bytes + length, suffix.size());
        rep_.small.tag = static_cast<unsigned char>(length + suffix.size());
        rep_.small.bytes[rep_.small.tag] = '\0';
    } else {
        std::string joined(detail::string_access::read(*this));
        joined.append(suffix);
        rep_.large = {255, new storage{std::move(joined)}};
    }
}
void detail::append_literal(@n@& dst, const char* bytes, @count@ count) {
    detail::string_access::append(dst, bytes, count);
}
@n@ detail::join_bytes(const char* a, @count@ n, const char* b, @count@ m) {
    const auto left = detail::byte_count(n);
    const auto right = detail::byte_count(m);
    if (m > __INT64_MAX__ - n) throw std::length_error("string length");
    if (left + right <= @n@::inline_capacity) {
        @n@ result(a,n);
        detail::append_literal(result,b,m);
        return result;
    }
    std::string bytes;
    bytes.reserve(left + right);
    bytes.append(a,left);
    bytes.append(b,right);
    return detail::string_access::own(std::move(bytes));
}
void @n@::clear() noexcept {
    if (!is_inline()) delete rep_.large.ptr;
    rep_.small = {};
}
