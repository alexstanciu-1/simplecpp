extern "C" void scpp_output_repeat(const char* bytes, int64_t size, int64_t count) {
    scpp::echo_string(scpp::str::repeat(scpp::string{bytes, size}, count));
}
