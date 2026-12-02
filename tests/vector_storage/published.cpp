#include "scpp/vectors.hpp"
#include <scpp/detail/trivial_append_cursor.hpp>
#include <cstring>
#include <stdexcept>
#include <utility>
static_assert(sizeof(scpp::vector_int64) == 24);
int main() {
    scpp::vector_int64 v;
    scpp::int64 n = 9;
    v.append(n);
    v.resize(n, n);
    v.set(0, scpp::int64{17});
    auto copy = v;
    v.remove(scpp::int64{0});
    auto moved = std::move(copy);
    const auto original = moved.size();
    try {
        auto cursor = scpp::detail::vector_cursor_access::borrow(moved);
        for (scpp::int64 i = 0; i < 64; ++i) cursor.append_from_index(i);
        cursor.append_from_index(1ULL << 32);
        return 2;
    } catch (const std::out_of_range& error) {
        if (std::strcmp(error.what(), "sequence_index_out_of_range") != 0) return 3;
    }
    if (moved.size() != original + 64 || moved.at(original) != 17) return 4;
    return moved.at(0) == 17 && v.at(0) == 9 && copy.empty() ? 0 : 1;
}
