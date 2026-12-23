namespace detail { struct string_access {
    static void append(@n@& dst, const char* bytes, @count@ count) {
        const auto n = detail::byte_count(count);
        if (!bytes && n) throw std::invalid_argument("null_string_pointer");
        if (n >= __INT64_MAX__ - static_cast<size_t>(dst.size())) throw std::length_error("string length");
        sdk_text_append_literal(dst.slot_, bytes, n);
    }
    static std::string_view read(const @n@& value) noexcept {
        return {value.data(), static_cast<size_t>(value.size())};
    }
    static void init(@n@& value, std::string_view bytes) {
        if (bytes.size() >= __INT64_MAX__) throw std::length_error("string length");
        sdk_text_bytes(value.slot_, bytes.data(), bytes.size());
    }
    static @n@ join(const char* a, size_t n, const char* b, size_t m) {
        return @n@{a,n,b,m};
    }
@classic_storage@}; }
@n@::@n@() noexcept { sdk_text_empty(slot_); }
@n@::~@n@() { sdk_text_drop(slot_); }
@n@::@n@(const @n@& other) { sdk_text_copy(slot_, other.slot_); }
@n@::@n@(@n@&& other) noexcept { sdk_text_move(slot_, other.slot_); }
@n@& @n@::operator=(const @n@& other) {
    if (this != &other) *this = @n@(other);
    return *this;
}
@n@& @n@::operator=(@n@&& other) noexcept {
    if (this != &other) sdk_text_replace(slot_, other.slot_);
    return *this;
}
