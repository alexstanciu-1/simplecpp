// Included once by generated hash.cpp. Native-width buckets need no typed table instantiations.
#include "concrete_index.hpp"
#include "hash_index.hpp"
#include "hash_storage.hpp"
#include <cstring>
#include <functional>
#include <string_view>
#include <stdexcept>
#include <utility>

namespace scpp::detail {
std::uint64_t hash_pointer(const void* key) noexcept { return hash_detail::mix64(static_cast<std::uint64_t>(reinterpret_cast<std::uintptr_t>(key))); }
std::uint64_t hash_integer(std::int64_t key) noexcept { return hash_detail::mix64(static_cast<std::uint64_t>(key)); }
std::uint64_t hash_string_bytes(const char* bytes, std::size_t size) noexcept {
    return hash_detail::mix64(static_cast<std::uint64_t>(std::hash<std::string_view>{}({bytes, size})));
}
}
