#ifndef SCPP_DETAIL_COLLECTION_OPERATIONS_HPP
#define SCPP_DETAIL_COLLECTION_OPERATIONS_HPP
#include <stddef.h>
#include <stdint.h>

namespace scpp::detail {
struct collection_slot { void* address; };
[[noreturn]] void collection_bounds(const char* message);
[[noreturn]] void collection_length(const char* message);
[[noreturn]] void collection_invalid(const char* message);
[[noreturn]] void collection_overflow(const char* message);
[[noreturn]] void collection_value_error(const char* message);
}

// A distinct placement argument avoids importing the standard allocation header.
inline void* operator new(size_t, scpp::detail::collection_slot slot) noexcept { return slot.address; }
inline void operator delete(void*, scpp::detail::collection_slot) noexcept {}
#endif
