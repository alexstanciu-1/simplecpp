#include <stdint.h>
#include <stdexcept>

extern "C" int64_t* scpp_scalar_element(int64_t* data, int64_t size, int64_t index) {
    if (index < 0 || index >= size) throw std::out_of_range("sequence_index_out_of_range");
    return data + index;
}

#include <new>
#include <scpp/vectors.hpp>

// Opaque local storage in the LLVM emitter is four aligned i64 words.
using vector_i64 = scpp::vector_int64;
static_assert(sizeof(vector_i64) <= 32 && alignof(vector_i64) <= 8);
extern "C" void scpp_vec_init(void* slot) noexcept { new (slot) vector_i64(); }
extern "C" void scpp_vec_copy(void* slot, const vector_i64* src) { new (slot) vector_i64(*src); }
extern "C" void scpp_vec_drop(vector_i64* v) noexcept { v->~vector_i64(); }
extern "C" int64_t scpp_vec_size(const vector_i64* v) { return v->size(); }
extern "C" void scpp_vec_append(vector_i64* v, int64_t value) { v->append(value); }
extern "C" void scpp_vec_set(vector_i64* v, int64_t index, int64_t value) { v->set(index, value); }
extern "C" int64_t scpp_vec_at(const vector_i64* v, int64_t index) { return v->at(index); }
extern "C" bool scpp_vec_next(const vector_i64* v, int64_t* pos, int64_t limit, int64_t* out) {
    return v->iteration_next(*pos, limit, *out);
}
extern "C" void scpp_vec_read_all(const vector_i64* v, int64_t* out, int64_t size) {
    for (int64_t i = 0; i < size; ++i) out[i] = v->at(i);
}

#include <scpp/fixed_array.hpp>
extern "C" int64_t scpp_fixed_index(int64_t index, int64_t limit) {
    return scpp::fixed_array_index(index, limit);
}
