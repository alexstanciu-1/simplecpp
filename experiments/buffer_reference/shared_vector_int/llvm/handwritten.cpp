#include "direct_vector.hpp"

extern "C" void fill_hand_cpp(direct_vector* values, std::int64_t count) {
    for (std::int64_t i = 0; i < count; ++i) {
        if (values->end == values->limit) {
            direct_vector_grow(values);
        }
        *values->end++ = i;
    }
}
