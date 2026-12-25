#include <scpp/conversions.hpp>
#include <scpp/output.hpp>
#include <scpp/string.hpp>
#include <cstdio>
#include <stdexcept>

// Both application backends use the same installed authored storage provider.
#include "string_operations.inc"

namespace scpp {
void echo_bytes(const char* bytes, std::size_t length) {
    if (length && std::fwrite(bytes, 1, length, stdout) != length)
        throw std::runtime_error("echo: stdout write failed");
}

void echo_string(const string& value) {
    echo_bytes(value.data(), static_cast<std::size_t>(value.size()));
}

}

extern "C" void scpp_output_bytes(const char* bytes, std::size_t length) {
    scpp::echo_bytes(bytes, length);
}

extern "C" void scpp_cleanup_echo(const char* bytes, std::size_t length) noexcept {
    scpp::echo_bytes(bytes, length);
}

extern "C" void scpp_string_echo(const scpp::string* value) {
    scpp::echo_string(*value);
}
