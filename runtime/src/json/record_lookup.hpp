#pragma once
#include <cstdint>
#include <span>
#include <string_view>

namespace scpp {
class Decoder;

namespace json {
// Private to synchronous read_record/read_leaf_record callbacks. The provider
// supplies the cursor and the caller retains both the lookup context and mask.
int next_indexed_field(Decoder&, const void*, int (*)(const void*, std::string_view), std::span<std::uint64_t>);
}
}
