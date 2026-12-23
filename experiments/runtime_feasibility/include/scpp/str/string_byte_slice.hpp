#pragma once
#include <scpp/string.hpp>
// Experiment-only subset. All corpus ranges are valid and nonnegative.
namespace scpp::str {
struct injected_failure {};
inline string string_byte_slice(const string& s, int64_t start, int64_t n) {
#ifdef TEST_UNWIND
    if (start == 42) throw injected_failure{};
#endif
    if (start < 0 || n < 0 || start > s.size() || n > s.size()-start)
        throw std::out_of_range("slice");
    return string(s.data()+start,n);
}
}
