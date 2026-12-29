#include "writer.hpp"
#include <cstdio>

namespace invoice = sales::orm::selectors::catalog_invoice;

static void print(const scpp::string& value) {
    std::fwrite(value.data(), 1, value.size(), stdout);
}

template<class Value, class Write>
static void nullable(scpp::Encoder& out, const char* field, const std::optional<std::optional<Value>>& value, Write write) {
    if (!value) return;
    out.field(field);
    if (*value) write(**value);
    else out.write_null();
}

int main(int argc, char** argv) {
    if (argc != 2) return 2;
    const std::string_view input(argv[1]);
    const auto projection = invoice::decode<invoice::selection::use_shallow>(
        scpp::string{input.data(), static_cast<scpp::int64>(input.size())});
    if (!projection) {
        const auto& error = projection.error();
        std::fputs("error|", stdout);
        print(error.get_message());
        std::fputs("|", stdout);
        print(error.get_file());
        std::printf("|%lld|heap-backed destination longer than inline", static_cast<long long>(error.get_line()));
        return 0;
    }
    using selected_type = typename decltype(projection)::value_type;
    const auto encoded = scpp::json::encode_fields(&*projection, [](const void* input, scpp::Encoder& out) {
        const auto& row = *static_cast<const selected_type*>(input);
        auto text = [&](const scpp::string& value) { out.write(value); };
        out.begin_object();
        nullable(out, "Id", row.Id, [&](scpp::int64 value) { out.write(value); });
        if (row.Number) { out.field("Number"); out.write(*row.Number); }
        if (row.CustomerName) { out.field("CustomerName"); out.write(*row.CustomerName); }
        nullable(out, "IssueDate", row.IssueDate, text);
        nullable(out, "DueDate", row.DueDate, text);
        nullable(out, "TaxRate", row.TaxRate, text);
        nullable(out, "DeliveryNote", row.DeliveryNote, [&](const auto&) {
            out.begin_object();
            out.end_object();
        });
        out.end_object();
    });
    if (!encoded.has_value()) return 3;
    std::fputs("ok|", stdout);
    print(encoded.value());
}
