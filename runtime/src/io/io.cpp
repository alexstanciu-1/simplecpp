#include "io_provider.hpp"
#include "streams.inc"
#include "../sequence/csv_controls.hpp"

namespace scpp::io {
result_or_false_int64 write_csv(const file_stream& stream, const vector_string& fields,
                                const string& separator, const string& enclosure, const string& escape,
                                const string& ending) {
    auto view = [](const string& s) { return std::string_view{s.data(), static_cast<std::size_t>(s.size())}; };
    const detail::csv_controls controls{view(separator), view(enclosure), view(escape)};
    std::string row;
    int64 position = 0;
    const auto limit = fields.iteration_limit();
    string value;
    bool first = true;
    while (fields.iteration_next(position, limit, value)) {
        if (!first) row.push_back(controls.separator);
        first = false;
        const auto field = view(value);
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
    row.append(view(ending));
    return write_bytes(stream, row);
}

result_or_false_int64 write_csv(const file_stream& stream, const vector_string& fields,
                                const string& sep, const string& enc, const string& esc) {
    return write_csv(stream, fields, sep, enc, esc, string{"\n"});
}
result_or_false_int64 write_csv(const file_stream& stream, const vector_string& fields,
                                const string& sep, const string& enc) {
    return write_csv(stream, fields, sep, enc, string{"\\"});
}
result_or_false_int64 write_csv(const file_stream& stream, const vector_string& fields, const string& sep) {
    return write_csv(stream, fields, sep, string{"\""});
}
result_or_false_int64 write_csv(const file_stream& stream, const vector_string& fields) {
    return write_csv(stream, fields, string{","});
}
}
#include "unix_socket.hpp"
#include "io_values.hpp"
