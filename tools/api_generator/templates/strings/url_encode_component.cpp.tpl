namespace str {
template<bool raw>
static string encode_component(const string& value) {
    return detail::string_access::own(detail::encode_url_bytes<raw>(detail::string_access::read(value)));
}
}
