#pragma once
@includes@
#include "scpp/decoder.hpp"

namespace scpp::json {
// A projected JSON record can validate and discard unselected values without building them.
class projection_decoder : public Decoder {
public:
    bool take_null() override = 0;
    virtual void skip_value() = 0;
    virtual std::uint64_t read_unsigned() = 0;
    virtual double read_floating() = 0;
};
exception read_projected_record(const string&, void*, void (*)(void*, projection_decoder&));
exception read_record(const string&, void*, void (*)(void*, Decoder&));
// For generated synchronous leaf readers. The consumer must keep text alive and
// unmodified until it finishes the document, including through other aliases.
exception read_leaf_record(const string&, void*, void (*)(void*, Decoder&));
}
