#ifndef SCPP_IR_GENERATOR_BOX_HPP
#define SCPP_IR_GENERATOR_BOX_HPP
#include <scpp/boxed.hpp>

namespace scpp_ir {
template<class Box>
struct generator_box {
    Box values, current;
    scpp::mixed key;
    scpp::int64 position{}, limit{};

    explicit generator_box(const Box& source) : values(source) {}
    void start() { position = 0; limit = values.iteration_limit(); }
    bool advance(bool keyed) {
        if (!keyed) return values.iteration_next(position, limit, current);
        scpp::int64 index{};
        scpp::string text;
        if (!values.iteration_next(position, limit, index, text, current)) return false;
        key = index < 0 ? scpp::mixed::from_string(text) : scpp::mixed::from_integer(index);
        return true;
    }
};
using generator_mixed = generator_box<scpp::mixed>;
using generator_dynamic = generator_box<scpp::dynamic>;
}
#endif
