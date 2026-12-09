#ifndef SCPP_IR_GENERATOR_VECTOR_HPP
#define SCPP_IR_GENERATOR_VECTOR_HPP
#include <scpp/vectors.hpp>

namespace scpp_ir {
struct generator_vector {
    scpp::vector_int64 values;
    int64_t position{}, limit{}, current{};
    explicit generator_vector(const scpp::vector_int64& source) : values(source) {}
    void start() { position = 0; limit = values.iteration_limit(); }
    bool advance() { return values.iteration_next(position, limit, current); }
};
}
#endif
