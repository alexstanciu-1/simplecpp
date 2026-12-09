#ifndef SCPP_SELECTOR_BATCH_V1
#define SCPP_SELECTOR_BATCH_V1
#include <scpp/string/type.hpp>
#include <optional>
#include <variant>
#include <vector>

namespace App::selected {
using field_value = std::variant<std::nullptr_t,bool,::scpp::int64,std::uint64_t,double,::scpp::string>;
struct identity_reader {
    void* context{};
    std::optional<::scpp::int64> (*read)(void*,std::string_view,const void*){};
};
struct selected_row {
    ::scpp::int64 root_id;
    std::ptrdiff_t parent, index;
    std::string_view relationship, model;
    std::optional<::scpp::int64> source_id;
};
struct selected_cell {
    std::ptrdiff_t row, index;
    std::string_view field;
    field_value value;
};
struct selected_sequence {
    std::ptrdiff_t row;
    std::string_view field;
    ::scpp::int64 size;
};
struct row_batch {
    std::vector<selected_row> rows;
    std::vector<selected_cell> cells;
    std::vector<selected_sequence> sequences;
};
struct location {
    const property* field{};
    std::ptrdiff_t index{-1};
};
struct visitor {
    virtual void begin_object(location, std::string_view, const void*) = 0;
    virtual void end_object() = 0;
    virtual void begin_sequence(location, ::scpp::int64) = 0;
    virtual void end_sequence() = 0;
    virtual void absent(location) = 0;
    virtual void scalar(location, bool) = 0;
    virtual void scalar(location, ::scpp::int64) = 0;
    virtual void scalar(location, std::uint64_t) = 0;
    virtual void scalar(location, double) = 0;
    virtual void scalar(location, const ::scpp::string&) = 0;
protected:
    ~visitor() = default;
};

namespace detail {
class RowConsumer final : public visitor {
    row_batch& batch;
    ::scpp::int64 root_id;
    identity_reader identity;
    std::ptrdiff_t current = -1;
    template<class V> void cell(location l,const V& v) {
        batch.cells.push_back({current,l.index,l.field->name,v});
    }
public:
    RowConsumer(row_batch& batch,::scpp::int64 id,identity_reader identity)
        : batch(batch), root_id(id), identity(identity) {}
    void begin_object(location l,std::string_view model,const void* object) override {
        auto id = identity.read ? identity.read(identity.context,model,object) : std::nullopt;
        auto next = static_cast<std::ptrdiff_t>(batch.rows.size());
        batch.rows.push_back({root_id,current,l.index,l.field ? l.field->name : std::string_view{},model,id});
        current = next;
    }
    void end_object() override { current = batch.rows[current].parent; }
    void begin_sequence(location l,::scpp::int64 size) override { batch.sequences.push_back({current,l.field->name,size}); }
    void end_sequence() override {}
    void absent(location l) override { cell(l,nullptr); }
    void scalar(location l,bool v) override { cell(l,v); }
    void scalar(location l,::scpp::int64 v) override { cell(l,v); }
    void scalar(location l,std::uint64_t v) override { cell(l,v); }
    void scalar(location l,double v) override { cell(l,v); }
    void scalar(location l,const ::scpp::string& v) override { cell(l,v); }
};

template<class Traverse>
void append_rows(row_batch& batch, ::scpp::int64 root_id, identity_reader identity, Traverse traverse) {
    auto rows = batch.rows.size(), cells = batch.cells.size(), sequences = batch.sequences.size();
    try {
        RowConsumer consumer(batch, root_id, identity);
        traverse(consumer);
    } catch (...) {
        batch.rows.resize(rows);
        batch.cells.resize(cells);
        batch.sequences.resize(sequences);
        throw;
    }
}
}
}
#endif
