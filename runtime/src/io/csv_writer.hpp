#pragma once
#include "../sequence/csv_controls.hpp"

namespace scpp::io {
// The native list and the SDK's borrowed prefix both expose size and checked at.
static result_or_false_int64 write_csv_row(const file_stream& stream, const auto& fields,
    std::string_view separator, std::string_view enclosure, std::string_view escape, std::string_view ending) {
    const detail::csv_controls controls{separator, enclosure, escape};
    std::string row;
    const auto limit = fields.size();
    bool first = true;
    for (int64 i = 0; i < limit; ++i) {
        const auto& value = fields.at(i);
        if (!first) row.push_back(controls.separator);
        first = false;
        const auto field = std::string_view(value.data(), static_cast<std::size_t>(value.size()));
        const bool quoted = field.find_first_of(" \t\r\n") != field.npos ||
            field.find(controls.separator) != field.npos || field.find(controls.enclosure) != field.npos ||
            field.find_first_of(controls.escape) != field.npos;
        if (!quoted) {
            row.append(field);
            continue;
        }
        row.push_back(controls.enclosure);
        bool escaped = false;
        for (char ch : field) {
            if (!controls.escapes(ch) && ch == controls.enclosure && !escaped) row.push_back(ch);
            row.push_back(ch);
            escaped = controls.escapes(ch);
        }
        row.push_back(controls.enclosure);
    }
    row.append(ending);
    return write_bytes(stream, row);
}
}
