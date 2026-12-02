#pragma once
#include <cstdint>

namespace scpp::detail::hash_detail {
[[nodiscard]] inline std::uint64_t mix64(std::uint64_t value) noexcept {
	value ^= value >> 16;
	value *= 0x85ebca6bull;
	value ^= value >> 13;
	value *= 0xc2b2ae35ull;
	value ^= value >> 16;
	return value;
}

}
