#include "output_provider.hpp"
#include "../sequence/sequence_semantics.hpp"

#include <cstdio>
#include <stdexcept>

namespace scpp {
void echo_bytes(const char* data, ::size_t length)
{
    if (std::fwrite(data, 1, length, stdout) != length) {
        throw std::runtime_error("echo: stdout write failed");
    }
}

#ifdef SCPP_OUTPUT_HAS_STRING
void echo_string(const string& value)
{
    echo_bytes(value.data(), static_cast<::size_t>(value.size()));
}
#endif

template<class T>
static void echo_number(T value)
{
    char buffer[128];
    echo_bytes(buffer, detail::format_decimal_into(value, buffer));
}

void echo_int(::int64_t value) { echo_number(value); }
void echo_uint(::uint64_t value) { echo_number(value); }
void echo_float(double value) { echo_number(value); }
void echo_php_bool(bool value) {
    const auto bytes = detail::boolean_text(value);
    echo_bytes(bytes.data(), bytes.size());
}
void echo_null(decltype(nullptr)) {
    const auto bytes = detail::null_text();
    echo_bytes(bytes.data(), bytes.size());
}
}
