#pragma once
#include <scpp/string.hpp>

namespace scpp::str {
inline string string_byte_slice(const string& source, int64_t start, int64_t count) {
    const auto size = source.size();
    if (start < 0 || count <= 0 || start >= size) return {};
    const auto available = size - start;
    return string(source.data() + start, count < available ? count : available);
}
}
