#include <stdint.h>
#include <stdexcept>

extern "C" int64_t* scpp_scalar_element(int64_t* data, int64_t size, int64_t index) {
    if (index < 0 || index >= size) throw std::out_of_range("sequence_index_out_of_range");
    return data + index;
}
