#ifndef SCPP_SELECTOR_JSON_V1
#define SCPP_SELECTOR_JSON_V1
#if __has_include(<scpp/json/encode_fields.hpp>)
#include <scpp/json/encode_fields.hpp>
namespace App::selected::detail {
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
}
#endif
#if __has_include(<scpp/json/decode_record.hpp>)
#include <scpp/json/decode_record.hpp>
#include <expected>
#include <utility>
namespace App::selected::detail {
template<class T,class Number> T projection_integer(::scpp::json::projection_decoder& d,Number n) {
    if (!std::in_range<T>(n)) d.reject("integer outside selected field range");
    return static_cast<T>(n);
}
template<class Value, auto Read>
std::expected<Value, scpp::exception> decode_projection(const scpp::string& text) {
    Value value;
    auto error = scpp::json::read_projected_record(text, &value, [](void* slot, scpp::json::projection_decoder& d) {
        *static_cast<Value*>(slot) = Read(d);
    });
    if (error.has_error()) return std::unexpected(std::move(error));
    return value;
}
}
#endif
#endif
