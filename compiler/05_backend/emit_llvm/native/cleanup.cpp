#include <scpp/exception.hpp>
#include <scpp/output.hpp>
#include <scpp/string.hpp>

extern "C" void scpp_cleanup_echo(const char* bytes, size_t size) noexcept {
    scpp::echo_bytes(bytes, size);
}

extern "C" [[noreturn]] void scpp_cleanup_throw(const char* message, int64_t size, int64_t line, const char* file) {
    scpp::throw_exception(scpp::make_exception(scpp::string{message, size}, line, file));
}

extern "C" void scpp_output_bytes(const char* bytes, size_t size) {
    scpp::echo_bytes(bytes, size);
}

extern "C" void scpp_output_repeat(const char* bytes, int64_t size, int64_t count) {
    scpp::echo_string(scpp::str::repeat(scpp::string{bytes, size}, count));
}
