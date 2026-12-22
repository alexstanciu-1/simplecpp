#include "string_list.hpp"

namespace {
const scpp::string& input_text(const void* ptr) { return *static_cast<const scpp::string*>(ptr); }
}

extern "C" void scpp_regex_match(void* present, void* output, void*, const void* pattern, const void* subject,
    scpp::int64 offset) {
    scpp::sdk_detail::string_rows row;
    row.finish(present, output, scpp::regex::match_row(input_text(pattern), input_text(subject), offset, row));
}

extern "C" void scpp_regex_split(void* present, void* output, void*, const void* pattern, const void* subject,
    scpp::int64 limit, scpp::int64 flags) {
    scpp::sdk_detail::string_rows row;
    row.finish(present, output, scpp::regex::split_strings(row, input_text(pattern), input_text(subject), limit, flags));
}

extern "C" void scpp_regex_grep(void* present, void* output, void*, const void* pattern, const void* items) {
    scpp::sdk_detail::string_rows row;
    row.finish(present, output, scpp::regex::grep_strings(input_text(pattern), scpp::sdk_detail::string_list(items),
        [&](scpp::int64, scpp::string value) { row.append(std::move(value)); }));
}

extern "C" void scpp_regex_filter(void* present, void* output, void*, const void* pattern, const void* replacement,
    const void* items, scpp::int64 limit) {
    scpp::sdk_detail::string_rows row;
    scpp::int64 total;
    row.finish(present, output, scpp::regex::rewrite_rows<false, scpp::int64>(input_text(pattern), input_text(replacement),
        scpp::sdk_detail::string_list(items), limit, total,
        [&](scpp::int64, scpp::string value) { row.append(std::move(value)); }));
}

extern "C" void scpp_regex_capture(void* present, void* payload, const void* pattern, const void* subject,
    void* output, scpp::int64 flags, scpp::int64 offset) {
    scpp::sdk_detail::string_rows row;
    const auto hit = scpp::regex::capture_numbered(input_text(pattern), input_text(subject), flags, offset, row);
    // Invalid flags throw before replacement. An invalid pattern writes an empty list and returns false.
    row.replace(output);
    *static_cast<scpp::int64*>(payload) = hit.has_value() ? hit.value() : 0;
    *static_cast<scpp::int64*>(present) = hit.has_value();
}
