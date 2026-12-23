#include "io_provider.hpp"
#include "streams.inc"
#include "csv_writer.hpp"

namespace scpp::io {
result_or_false_int64 write_csv(const file_stream& stream, const vector_string& fields,
                                const string& separator, const string& enclosure, const string& escape,
                                const string& ending) {
    auto view = [](const string& s) { return std::string_view{s.data(), static_cast<std::size_t>(s.size())}; };
    return write_csv_row(stream, fields, view(separator), view(enclosure), view(escape), view(ending));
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
