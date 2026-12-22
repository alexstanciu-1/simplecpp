#include "string_list.hpp"
#include <regex/typed_captures.inc>

namespace {
const scpp::string& input_text(const void* ptr) { return *static_cast<const scpp::string*>(ptr); }
void publish_match_count(void* present, void* payload, const scpp::result_or_false_int64& result) {
    *static_cast<scpp::int64*>(payload) = result.has_value() ? result.value() : 0;
    *static_cast<scpp::int64*>(present) = result.has_value();
}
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

extern "C" void scpp_regex_replace_rows(void* present, void* output, void*, const void* pattern, const void* replacement,
    const void* items, scpp::int64 limit, void* count) {
    scpp::sdk_detail::string_rows row;
    scpp::int64 discarded;
    auto& total = count ? *static_cast<scpp::int64*>(count) : discarded;
    row.finish(present, output, scpp::regex::rewrite_rows<true, scpp::int64>(input_text(pattern), input_text(replacement),
        scpp::sdk_detail::string_list(items), limit, total,
        [&](scpp::int64, scpp::string value) { row.append(std::move(value)); }));
}

namespace {
// The destination is a vector of collection records. Its provider owns
// C++ shell construction and field transfer, including rollback on failure.
class capture_table {
    const scpp_ir::sequence_layout& layout;
    scpp_ir::buffer_header rows;
public:
    explicit capture_table(const void* provider)
        : layout(*static_cast<const scpp_ir::sequence_layout*>(provider)) {
        if (layout.alignment != alignof(scpp_ir::buffer_header)
                || !layout.move || !layout.destroy) scpp_ir::buffer_failure(3);
    }
    capture_table(const capture_table&) = delete;
    ~capture_table() { scpp_ir::buffer_drop(layout, rows); }
    capture_table fresh() const { return capture_table(&layout); }
    capture_table& operator=(capture_table&& other) {
        if (&layout != &other.layout) scpp_ir::buffer_failure(3);
        scpp_ir::buffer_replace(layout, rows, other.rows);
        return *this;
    }
    void append(auto row) {
        if (layout.width != sizeof(row.storage())) scpp_ir::buffer_failure(3);
        if (rows.live == rows.limit) {
            if (rows.live == UINT32_MAX) scpp_ir::buffer_failure(3);
            scpp_ir::buffer_grow(layout, rows, std::min<uint64_t>(UINT32_MAX, uint64_t(rows.live) * 2 + 1));
        }
        scpp_ir::buffer_append(layout, rows, &row.storage(), &layout);
    }
    void publish(void* out, bool success) {
        if (!success) scpp_ir::buffer_shrink(layout, rows, 0);
        scpp_ir::buffer_replace(layout, *static_cast<scpp_ir::buffer_header*>(out), rows);
    }
};

void make_table(void* present, void* output, const void* pattern, const void* subject, scpp::int64 offset,
                const void* layout, scpp::regex::matrix_order order) {
    capture_table rows(layout);
    auto result = scpp::regex::numbered_matrix<scpp::sdk_detail::string_rows>(
        input_text(pattern), input_text(subject), offset, order, rows);
    if (result.has_value()) rows.publish(output, true);
    *static_cast<scpp::int64*>(present) = result.has_value();
}
}

extern "C" void scpp_regex_rows(void* present, void* output, void*, const void* pattern, const void* subject,
    scpp::int64 offset, const void* layout) {
    make_table(present, output, pattern, subject, offset, layout, scpp::regex::matrix_order::rows);
}

extern "C" void scpp_regex_columns(void* present, void* output, void*, const void* pattern, const void* subject,
    scpp::int64 offset, const void* layout) {
    make_table(present, output, pattern, subject, offset, layout, scpp::regex::matrix_order::observed_columns);
}

extern "C" void scpp_regex_grep_map(void* present, void* k, void* v, void* h, void* b,
    const void* pattern, const void* items) {
    scpp::sdk_detail::staged_map<scpp::string, scpp::int64> output;
    const bool success = scpp::regex::grep_strings(input_text(pattern), scpp::sdk_detail::string_list(items),
        [&](scpp::int64 index, const scpp::string& value) { output.put(index, value); });
    if (success) output.replace(k, v, h, b);
    *static_cast<scpp::int64*>(present) = success;
}

namespace {
template<bool Keep, class Key>
void rewrite_map(void* present, void* k, void* v, void* h, void* b, const void* pattern, const void* replacement,
    const void* keys, const void* items, scpp::int64 limit, void* changed) {
    scpp::sdk_detail::staged_map<scpp::string, Key> output;
    scpp::int64 discarded;
    auto& count = changed ? *static_cast<scpp::int64*>(changed) : discarded;
    const bool success = scpp::regex::rewrite_rows<Keep, Key>(input_text(pattern), input_text(replacement),
        scpp::sdk_detail::keyed_strings<Key>(keys, items), limit, count,
        [&](const Key& key, const scpp::string& value) { output.put(key, value); });
    if (success) output.replace(k, v, h, b);
    *static_cast<scpp::int64*>(present) = success;
}
}

namespace {
using named_strings = scpp::sdk_detail::staged_map<scpp::string, scpp::string>;

// General regex functions enumerate numeric keys first. PHP interleaves names and numbers.
bool named_matches(const void* pattern, const void* subject, scpp::int64 offset, auto accept) {
    capture_pattern compiled(input_text(pattern));
    const auto text = bytes(input_text(subject));
    return compiled.data && compiled.each(text, capture_offset(offset, text.size()), [&](int n, size_t, size_t) {
        return accept(make_named_row<named_strings>(compiled, text, n));
    });
}
}

extern "C" void scpp_regex_named(void* present, void* k, void* v, void* h, void* b, const void* pattern,
    const void* subject, scpp::int64 offset) {
    named_strings row;
    const bool success = named_matches(pattern, subject, offset, [&](auto match) {
        row = std::move(match);
        return false;
    });
    if (success) row.replace(k, v, h, b);
    *static_cast<scpp::int64*>(present) = success;
}

extern "C" void scpp_regex_named_rows(void* present, void* output, void*, const void* pattern, const void* subject,
    scpp::int64 offset, const void* layout) {
    capture_table rows(layout);
    const bool success = named_matches(pattern, subject, offset, [&](auto match) {
        rows.append(std::move(match));
        return true;
    });
    if (success) rows.publish(output, true);
    *static_cast<scpp::int64*>(present) = success;
}
