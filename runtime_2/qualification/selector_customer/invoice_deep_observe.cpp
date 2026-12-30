#include "writer.hpp"
#include <cstdio>

namespace invoice = sales::orm::selectors::catalog_invoice;

static void print(const scpp::string& value) {
    std::fwrite(value.data(), 1, value.size(), stdout);
}

int main(int argc, char** argv) {
    if (argc != 2) return 2;
    const std::string_view input(argv[1]);
    const auto projection = invoice::decode<invoice::selection::use_selection>(
        scpp::string{input.data(), static_cast<scpp::int64>(input.size())});
    if (!projection) {
        const auto& error = projection.error();
        std::fputs("error|", stdout);
        print(error.get_message());
        std::fputs("|", stdout);
        print(error.get_file());
        std::printf("|%lld", static_cast<long long>(error.get_line()));
        return 0;
    }
    using selected_type = typename decltype(projection)::value_type;
    const auto encoded = scpp::json::encode_fields(&*projection, [](const void* input, scpp::Encoder& out) {
        const auto& row = *static_cast<const selected_type*>(input);
        out.begin_object();
        if (row.Number) { out.field("Number"); out.write(*row.Number); }
        if (row.CustomerName) { out.field("CustomerName"); out.write(*row.CustomerName); }
        if (row.DeliveryNote) {
            out.field("DeliveryNote");
            if (*row.DeliveryNote) {
                out.begin_object();
                if ((*row.DeliveryNote)->Text) { out.field("Text"); out.write(*(*row.DeliveryNote)->Text); }
                out.end_object();
            } else {
                out.write_null();
            }
        }
        if (row.Items) {
            out.field("Items");
            out.begin_array();
            for (const auto& item : *row.Items) {
                out.begin_object();
                if (item.Description) { out.field("Description"); out.write(*item.Description); }
                out.end_object();
            }
            out.end_array();
        }
        out.end_object();
    });
    if (!encoded.has_value()) return 3;
    std::fputs("ok|", stdout);
    print(encoded.value());
}
