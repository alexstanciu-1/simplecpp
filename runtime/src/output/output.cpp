#include "output_provider.hpp"

#include <charconv>
#include <cstdio>
#include <stdexcept>
#include <system_error>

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
    char buffer[64];
    const auto result = std::to_chars(buffer, buffer + sizeof(buffer), value);
    if (result.ec != std::errc{}) {
        throw std::runtime_error("echo: number formatting failed");
    }
    echo_bytes(buffer, static_cast<::size_t>(result.ptr - buffer));
}

void echo_int(::int64_t value) { echo_number(value); }
void echo_uint(::uint64_t value) { echo_number(value); }
void echo_float(double value) { echo_number(value); }
void echo_php_bool(bool value) { if (value) echo_bytes("1", 1); }
}

extern "C" void fresh_print_bool(::int64_t value) { scpp::echo_php_bool(value != 0); }
extern "C" void fresh_print_float(double value) { scpp::echo_float(value); }

// LLVM literals supply a borrowed buffer whose byte count fits the target address space.
extern "C" void scpp_llvm_echo_bytes(const char* data, ::uint64_t length)
{
    scpp::echo_bytes(data, static_cast<::size_t>(length));
}

#ifdef SCPP_OUTPUT_HAS_STRING
// Each callback borrows its argument until it returns or unwinds. The runtime
// keeps string layout private and destroys nested owners in reverse order.
extern "C" void scpp_llvm_with_string(const char* data, ::int64_t length, void (*body)(const scpp::string*))
{
    const scpp::string message(data, length);
    body(&message);
}

extern "C" void scpp_llvm_with_string_copy(const scpp::string* source, void (*body)(const scpp::string*))
{
    const scpp::string copy(*source);
    body(&copy);
}

extern "C" void scpp_llvm_echo_string(const scpp::string* value)
{
    scpp::echo_string(*value);
}

// The callback borrows both live locals; changing message leaves its copy intact.
extern "C" void scpp_llvm_with_string_pair(const char* data, ::int64_t length,
    void (*body)(scpp::string*, scpp::string*))
{
    scpp::string message(data, length);
    scpp::string copy(message);
    body(&message, &copy);
}

extern "C" void scpp_llvm_assign_string_bytes(scpp::string* destination, const char* data, ::int64_t length)
{
    *destination = scpp::string(data, length);
}

extern "C" void scpp_llvm_append_string_bytes(scpp::string* destination, const char* data, ::int64_t length)
{
    destination->append(scpp::string(data, length));
}

extern "C" void scpp_llvm_append_string(scpp::string* destination, const scpp::string* suffix)
{
    destination->append(*suffix);
}

// Previously published single-local LLVM objects reference this entry point.
extern "C" void scpp_llvm_echo_initialized_string(const char* data, ::int64_t length)
{
    scpp_llvm_with_string(data, length, scpp_llvm_echo_string);
}
#endif
