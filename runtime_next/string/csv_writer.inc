#include "string_list.hpp"
#include <io/csv_writer.hpp>

extern "C" void scpp_write_csv(void* present, void* payload, const void* stream, const void* fields,
    const void* separator, const void* enclosure, const void* escape, const void* ending) {
    const auto control = [](const void* input, std::string_view fallback) {
        if (!input) return fallback;
        const auto& text = *static_cast<const scpp::string*>(input);
        return std::string_view(text.data(), static_cast<std::size_t>(text.size()));
    };
    auto written = scpp::io::write_csv_row(*static_cast<const scpp::file_stream*>(stream),
        scpp::sdk_detail::string_list(fields), control(separator, ","), control(enclosure, "\""),
        control(escape, "\\"), control(ending, "\n"));
    *static_cast<scpp::int64*>(payload) = written.has_value() ? written.value() : 0;
    *static_cast<scpp::int64*>(present) = written.has_value();
}
