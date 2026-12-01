#include "reflection.hpp"
#include "all.hpp"
#include "empty.hpp"
#include <stdexcept>

using namespace App::selected;
namespace metadata = App::metadata::module_billing;
using ORM_column = attribute<App::scpp_records::ORM_column>;

// Exercise module membership independently of SQL mapping, including property-only matches.
struct MetadataTrace final : metadata_visitor {
    int models = 0, members = 0, ends = 0;
    bool filtered = true, in_extra = false;
    using Extra = App::scpp_records::PropertyOnly;
    using Label = attribute<App::scpp_records::ValidationLabel>;

    void begin_model(const model_descriptor& model, attribute_set attrs) override {
        ++models;
        in_extra = &model == &metadata::model_of<Extra>;
        if (in_extra && (attrs.count || model.properties.size() != 2))
            throw std::logic_error("incomplete property-only model");
    }
    void member(const schema_property& member, attribute_set attrs) override {
        ++members;
        if (in_extra && member.field == &reflect<Extra>().property_Code) {
            if (!attrs.get<ORM_column>() || (attrs.get<Label>() != nullptr) == filtered)
                throw std::logic_error("incorrect group payloads");
        }
    }
    void end_model() override { ++ends; }
};

static_assert(&metadata::entry_model == &metadata::model_of<App::scpp_records::InvoiceData>);

const property* other_items() {
    MetadataTrace trace;
    metadata::group_missing::visit(trace);
    if (trace.models || trace.members || trace.ends) throw std::logic_error("nonempty missing group");
    metadata::group_orm::visit(trace);
    if (trace.models != 3 || trace.members != 4 || trace.ends != 3) throw std::logic_error("wrong ORM inventory");
    trace = {};
    trace.filtered = false;
    metadata::all::visit(trace);
    if (trace.models != 9 || trace.members <= 4 || trace.ends != trace.models) throw std::logic_error("wrong unfiltered inventory");
    return &reflect<App::scpp_records::InvoiceData>().property_Items;
}
