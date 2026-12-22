extern "C" void scpp_cleanup_echo(const char* bytes, size_t size) noexcept {
    scpp::echo_bytes(bytes, size);
}

extern "C" void scpp_output_bytes(const char* bytes, size_t size) {
    scpp::echo_bytes(bytes, size);
}

extern "C" void scpp_output_int(int64_t value) {
    scpp::echo_int(value);
}

extern "C" void scpp_string_echo(const scpp::string* value) {
    scpp::echo_string(*value);
}

extern "C" void scpp_string_format_int64(void* slot, int64_t value) {
    new (slot) scpp::string(scpp::str::format_int64(value));
}

extern "C" void scpp_string_repeat(void* slot, const char* bytes, int64_t size, int64_t count) {
    new (slot) scpp::string(scpp::str::repeat(scpp::string{bytes, size}, count));
}

extern "C" void scpp_string_format_uint8(void* slot, int64_t value) {
    new (slot) scpp::string(scpp::str::format_uint8(static_cast<uint8_t>(value)));
}

extern "C" void scpp_string_format_bool(void* slot, int64_t value) {
    new (slot) scpp::string(scpp::str::format_bool(value != 0));
}
