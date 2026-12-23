#include <scpp/fixed_array.hpp>
extern "C" int64_t scpp_fixed_index(int64_t index, int64_t limit) {
    return scpp::fixed_array_index(index, limit);
}
