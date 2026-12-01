#ifndef SCPP_SELECTOR_ROWS_V1
#define SCPP_SELECTOR_ROWS_V1
#include <scpp/json/encode_fields.hpp>
#include <array>
#include <cstdint>
#include <cstddef>
#include <optional>
#include <type_traits>
#include <stdexcept>
#include <string_view>
#include <variant>
#include <vector>

#if __has_include(<scpp/json/decode_record.hpp>)
#include <scpp/json/decode_record.hpp>
#include <expected>
#include <utility>
#endif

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
#if __has_include(<scpp/json/decode_record.hpp>)
template<class T,class Number> T projection_integer(::scpp::json::projection_decoder& d,Number n) {
    if (!std::in_range<T>(n)) d.reject("integer outside selected field range");
    return static_cast<T>(n);
}
inline std::nullptr_t read_null(::scpp::json::projection_decoder& d) {
    if (!d.take_null()) d.reject("expected null");
    return nullptr;
}
#endif
class JsonConsumer final : public visitor {
    ::scpp::Encoder& out;
    void key(location l) { if (l.field && l.index < 0) out.field(l.field->name); }
public:
    explicit JsonConsumer(::scpp::Encoder& out) : out(out) {}
    void begin_object(location l,std::string_view,const void*) override { key(l); out.begin_object(); }
    void end_object() override { out.end_object(); }
    void begin_sequence(location l,::scpp::int64 size) override { key(l); out.sequence(size); }
    void end_sequence() override { out.end_array(); }
    void absent(location l) override { key(l); out.write_null(); }
    void scalar(location l,bool v) override { key(l); out.write(v); }
    void scalar(location l,::scpp::int64 v) override { key(l); out.write(v); }
    void scalar(location l,std::uint64_t v) override { key(l); out.write_unsigned(v); }
    void scalar(location l,double v) override { key(l); out.write(v); }
    void scalar(location l,const ::scpp::string& v) override { key(l); out.write(v); }
};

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
template<class V,class Read> decltype(auto) read_slot(const V& values, ::scpp::int64 i, Read fallback) {
    if constexpr (requires { values.scpp_escape_read_slot(i); }) return values.scpp_escape_read_slot(i);
    else return fallback();
}
}
}
#endif
