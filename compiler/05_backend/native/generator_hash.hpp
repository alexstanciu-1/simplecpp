#ifndef SCPP_IR_GENERATOR_HASH_HPP
#define SCPP_IR_GENERATOR_HASH_HPP
#include <scpp/hashes.hpp>

namespace scpp_ir {
struct generator_hash {
    scpp::hash_int64_string values;
    scpp::int64 position{}, limit{}, current{};
    scpp::string key;
    explicit generator_hash(const scpp::hash_int64_string& source) : values(source) {}
    explicit generator_hash(scpp::hash_int64_string&& source) : values(static_cast<scpp::hash_int64_string&&>(source)) {}
    void start() { position = 0; limit = values.iteration_limit(); }
    bool advance(bool keyed) {
        return keyed ? values.iteration_next(position, limit, key, current)
                     : values.iteration_next(position, limit, current);
    }
};
}
#endif
