#ifndef SCPP_METADATA_VISIT_V1
#define SCPP_METADATA_VISIT_V1
#include <span>

namespace App::selected {
struct model_descriptor;
struct schema_property {
    const property* field;
    const model_descriptor* target;
};
struct model_descriptor {
    std::string_view name;
    attribute_set attributes;
    std::span<const schema_property> properties;
};
struct metadata_visitor {
    virtual void begin_model(const model_descriptor&, attribute_set) = 0;
    virtual void member(const schema_property&, attribute_set) = 0;
    virtual void end_model() = 0;
protected:
    ~metadata_visitor() = default;
};
namespace detail {
struct member_match { const schema_property* member; attribute_set attributes; };
struct model_match {
    const model_descriptor* model;
    attribute_set attributes;
    std::span<const member_match> members;
};
inline void visit_metadata(std::span<const model_match> models, metadata_visitor& out) {
    for (const auto& match : models) {
        out.begin_model(*match.model, match.attributes);
        for (const auto& member : match.members) out.member(*member.member, member.attributes);
        out.end_model();
    }
}
}
}
#endif
