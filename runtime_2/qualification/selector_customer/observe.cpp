#include "model.cpp"
#include "picked.hpp"
#include <cstdio>

namespace codec = scpp_ir::selectors::catalog_picked;
static auto text(std::string_view s) {
    return scpp::string{s.data(),static_cast<scpp::int64>(s.size())};
}
static void print(const scpp::string& value) {
    std::fwrite(value.data(), 1, value.size(), stdout);
}
static void write_town(scpp::Encoder& out, const codec::internal::projection_0& town) {
    out.begin_object();
    if (town.Name) { out.field("Name"); out.write(*town.Name); }
    out.end_object();
}
int main(int argc, char** argv) {
    if (argc == 3 && std::string_view(argv[1]) == "encode") {
        auto model = scpp_scalar::decode_json_r_Customer(text(argv[2]));
        if (!model.has_value()) return 4;
        const auto* borrowed = static_cast<const codec::model*>(static_cast<const void*>(&model->value));
        auto encoded = codec::encode_selected(borrowed);
        if (!encoded.has_value()) return 5;
        print(encoded.value());
        return 0;
    }
    if (argc != 2) return 2;
    auto projected = codec::decode_selected(text(argv[1]));
    if (!projected) {
        std::fputs("error|", stdout);
        const auto& error = projected.error();
        print(error.get_message());
        std::fputs("|", stdout);
        print(error.get_file());
        std::printf("|%lld|heap-backed destination longer than inline", static_cast<long long>(error.get_line()));
        return 0;
    }
    const auto json = scpp::json::encode_fields(&*projected, [](const void* input, scpp::Encoder& out) {
        const auto& row = *static_cast<const codec::internal::projection_2*>(input);
        out.begin_object();
        if (row.Id) { out.field("Id"); out.write(*row.Id); }
        if (row.Address) {
            out.field("Address"); out.begin_object();
            if (row.Address->City) { out.field("City"); write_town(out, *row.Address->City); }
            out.end_object();
        }
        if (row.Active) { out.field("Active"); out.write(scpp::bool_t{*row.Active}); }
        if (row.Codes) {
            out.field("Codes"); out.sequence(row.Codes->size());
            for (auto number : *row.Codes) out.write(number);
            out.end_array();
        }
        if (row.Towns) {
            out.field("Towns"); out.sequence(row.Towns->size());
            for (const auto& town : *row.Towns) write_town(out, town);
            out.end_array();
        }
        out.end_object();
    });
    if (!json.has_value()) return 3;
    std::fputs("ok|", stdout);
    print(json.value());
}
