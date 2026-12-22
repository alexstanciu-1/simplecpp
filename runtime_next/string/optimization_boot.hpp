#pragma once
// Publish failure edges through the matching C symbols in boot.cpp. The
// consumer must never get a private copy of the exception type information.
#define SCPP_SDK_BOOT_HPP
#include <cstddef>
#include <cstdint>
extern "C" [[noreturn]] void scpp_cleanup_throw(const char*, int64_t, int64_t, const char*);
extern "C" [[noreturn]] void scpp_buffer_failure(int);
namespace scpp_boot {
[[noreturn, gnu::always_inline]] inline void raise(const char* bytes, std::size_t n, int64_t line, const char* file) {
    scpp_cleanup_throw(bytes,n,line,file);
}
}
namespace scpp_ir {
[[noreturn, gnu::always_inline]] inline void buffer_failure(int code) { scpp_buffer_failure(code); }
}
