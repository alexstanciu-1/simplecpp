#include <scpp/json/encode_fields.hpp>

// Keep the optional JSON dependency separate from diagnostic output and boxing.
extern "C" void scpp_structural_json(scpp::result_string* out, const void* input, scpp::Encoder::visit visit) {
    *out = scpp::json::encode_fields(input, visit);
}
