#include "scpp/value_error.hpp"
#include <algorithm>

#include <optional>
#include <vector>
#include <type_traits>
#include "scalars.inc"

namespace {
using namespace scpp;
std::string_view bytes(const string& value) {
    return {value.data(), static_cast<std::size_t>(value.size())};
}

string owned(std::string_view value) {
    return value.empty() ? string{} : string{value.data(), static_cast<int64>(value.size())};
}

// Capturing operations share a compiled pattern and a full ovector for one source call.
struct capture_pattern {
    std::unique_ptr<pcre2_code, decltype(&pcre2_code_free)> code{nullptr, pcre2_code_free};
    std::unique_ptr<pcre2_match_data, decltype(&pcre2_match_data_free)> data{nullptr, pcre2_match_data_free};
    bool utf = false;

    explicit capture_pattern(const string& pattern) {
        pattern_body body;
        if (!parse(bytes(pattern), body)) return;
        int error;
        PCRE2_SIZE offset;
        code.reset(pcre2_compile(reinterpret_cast<PCRE2_SPTR>(body.bytes.data()), body.bytes.size(),
                                 body.options, &error, &offset, nullptr));
        if (!code) return;
        data.reset(pcre2_match_data_create_from_pattern(code.get(), nullptr));
        uint32_t options = 0;
        pcre2_pattern_info(code.get(), PCRE2_INFO_ALLOPTIONS, &options);
        utf = (options & PCRE2_UTF) != 0;
    }

    int find(std::string_view text, size_t offset, uint32_t flags) const {
        return pcre2_match(code.get(), reinterpret_cast<PCRE2_SPTR>(text.data()), text.size(),
                           offset, flags, data.get(), nullptr);
    }

    std::string_view capture(std::string_view text, int index) const {
        const auto* pair = pcre2_get_ovector_pointer(data.get()) + index * 2;
        if (pair[0] == PCRE2_UNSET) return {};
        return text.substr(pair[0], pair[1] - pair[0]);
    }

    // The callback returns false once its limit is satisfied.
    template<class Visit>
    bool each(std::string_view text, size_t offset, Visit visit) const {
        uint32_t flags = 0;
        while (offset <= text.size()) {
            const int count = find(text, offset, flags);
            if (count == PCRE2_ERROR_NOMATCH) {
                if (!flags || offset == text.size()) break;
                ++offset;
                while (utf && offset < text.size() && (static_cast<unsigned char>(text[offset]) & 0xc0) == 0x80)
                    ++offset;
                flags = 0;
                continue;
            }
            if (count < 0) return false;
            const auto* bounds = pcre2_get_ovector_pointer(data.get());
            if (!visit(count, bounds[0], bounds[1])) break;
            offset = bounds[1];
            flags = bounds[0] == bounds[1] ? PCRE2_NOTEMPTY_ATSTART | PCRE2_ANCHORED : 0;
        }
        return true;
    }
};

void validate_match_flags(int64 flags, bool all) {
    if ((!all && flags != 0) || (all && flags != 0 && flags != 1 && flags != 2))
        throw ValueError("unsupported match flags");
}

void validate_limit(int64 limit) {
    if (limit < -1) throw ValueError("regex limit must be -1 or nonnegative");
}

void expand(std::string& output, std::string_view replacement, const capture_pattern& pattern,
            std::string_view subject, int count) {
    for (size_t i = 0; i < replacement.size(); ++i) {
        char ch = replacement[i];
        if (ch == '$' || ch == '\\') {
            size_t pos = i + 1;
            bool braced = ch == '$' && pos < replacement.size() && replacement[pos] == '{';
            if (braced) ++pos;
            const auto first = pos;
            int index = 0;
            while (pos < replacement.size() && replacement[pos] >= '0' && replacement[pos] <= '9') {
                if (index < count) index = index * 10 + replacement[pos] - '0';
                ++pos;
            }
            if (pos > first && (!braced || (pos < replacement.size() && replacement[pos] == '}'))) {
                if (index < count) output.append(pattern.capture(subject, index));
                i = braced ? pos : pos - 1;
                continue;
            }
        }
        output.push_back(ch);
    }
}

template<class Render>
bool rewrite(const capture_pattern& pattern, std::string_view text, int64 limit,
             std::string& output, int64& changed, Render render) {
    size_t copied = 0;
    if (limit != 0 && !pattern.each(text, 0, [&](int count, size_t start, size_t end) {
        output.append(text.substr(copied, start - copied));
        render(output, count);
        copied = end;
        return ++changed != limit;
    })) return false;
    output.append(text.substr(copied));
    return true;
}

bool rewrite_string(const capture_pattern& compiled, const string& replacement, const string& subject,
                    int64 limit, std::string& output, int64& changed) {
    const auto text = bytes(subject);
    return rewrite(compiled, text, limit, output, changed, [&](std::string& out, int count) {
        expand(out, bytes(replacement), compiled, text, count);
    });
}

size_t capture_offset(int64 offset, int64 size) {
    return offset < 0 ? static_cast<size_t>(std::max(int64{0}, size + offset)) : static_cast<size_t>(offset);
}
}

namespace scpp::regex {

namespace {
bool match_row(const string& pattern, const string& subject, int64 offset, auto& row) {
    capture_pattern compiled(pattern);
    if (!compiled.data) return false;
    auto text = bytes(subject);
    if (!compiled.each(text, capture_offset(offset, subject.size()), [&](int count, size_t, size_t) {
        for (int i = 0; i < count; ++i) row.append(owned(compiled.capture(text, i)));
        return false;
    })) return false;
    return true;
}

result_or_false_int64 capture_numbered(const string& pattern, const string& subject, int64 flags, int64 offset, auto& row) {
    validate_match_flags(flags, false);
    if (!match_row(pattern, subject, offset, row)) return result_or_false_int64::from_false();
    return result_or_false_int64{int64{row.size() != 0}};
}

template<class Keep>
bool grep_strings(const string& pattern, const auto& input, Keep keep) {
    capture_pattern compiled(pattern);
    if (!compiled.data) return false;
    for (int64 i = 0; i < input.size(); ++i) {
        auto value = input.at(i);
        const auto count = compiled.find(bytes(value), 0, 0);
        if (count == PCRE2_ERROR_NOMATCH) continue;
        if (count < 0) return false;
        keep(i, std::move(value));
    }
    return true;
}
}

result_or_false_string replace(const string& pattern, const string& replacement, const string& subject, int64 limit, int64& changed) {
    validate_limit(limit);
    changed = 0;
    capture_pattern compiled(pattern);
    if (!compiled.data) return result_or_false_string::from_false();
    std::string output;
    if (!rewrite_string(compiled, replacement, subject, limit, output, changed)) return result_or_false_string::from_false();
    return result_or_false_string{owned(output)};
}

result_or_false_string replace(const string& pattern, const string& replacement, const string& subject, int64 limit) {
    int64 changed;
    return replace(pattern, replacement, subject, limit, changed);
}

result_or_false_string replace(const string& pattern, const string& replacement, const string& subject) {
    return replace(pattern, replacement, subject, -1);
}

namespace {
template<bool KeepMisses, class Key, class Input, class Keep>
bool rewrite_rows(const string& pattern, const string& replacement, const Input& input, int64 limit, int64& total, Keep keep) {
    validate_limit(limit);
    total = 0;
    capture_pattern compiled(pattern);
    if (!compiled.data) return false;
    int64 position = 0;
    const auto stop = input.iteration_limit();
    Key key{};
    string subject;
    while (input.iteration_next(position, stop, key, subject)) {
        int64 changed = 0;
        std::string row;
        const bool ok = rewrite_string(compiled, replacement, subject, limit, row, changed);
        total += changed;
        if (!ok) return false;
        if (changed) keep(key, owned(row));
        else if constexpr (KeepMisses) keep(key, std::move(subject));
    }
    return true;
}

bool collect_split(auto& fields, const string& pattern, const string& subject, int64 limit, int64 flags, auto make) {
    capture_pattern compiled(pattern);
    if (!compiled.data) return false;
    const auto text = bytes(subject);
    size_t copied = 0;
    int64 pieces = 0;
    auto append = [&](std::string_view field, int64 offset) {
        if ((flags & 1) && field.empty()) return false;
        fields.append(make(owned(field), offset));
        return true;
    };
    if (limit != 1 && !compiled.each(text, 0, [&](int count, size_t start, size_t end) {
        if (append(text.substr(copied, start - copied), copied)) ++pieces;
        if (flags & 2) {
            const auto* pairs = pcre2_get_ovector_pointer(compiled.data.get());
            for (int i = 1; i < count; ++i) {
                const auto from = pairs[2 * i];
                if (from == PCRE2_UNSET) append({}, -1);
                else append(text.substr(from, pairs[2 * i + 1] - from), from);
            }
        }
        copied = end;
        return limit <= 0 || pieces < limit - 1;
    })) return false;
    append(text.substr(copied), copied);
    return true;
}
}

bool split_strings(auto& fields, const string& pattern, const string& subject, int64 limit, int64 flags) {
    validate_limit(limit);
    if (flags & 4) throw ValueError("regex_split offset captures are unsupported");
    return collect_split(fields, pattern, subject, limit, flags, [](string field, int64) { return field; });
}
}

namespace scpp::regex {
result_or_false_int64 preg_match(const string& pattern, const string& subject) {
    const auto result = search(pattern, subject);
    if (result == outcome::invalid_pattern || result == outcome::engine_error)
        return result_or_false_int64::from_false();
    return result_or_false_int64{int64{result == outcome::match}};
}

result_or_false_int64 preg_match_all(const string& pattern, const string& subject) {
    capture_pattern compiled(pattern);
    int64 hits = 0;
    if (!compiled.data || !compiled.each(bytes(subject), 0, [&](int, size_t, size_t) {
        ++hits;
        return true;
    })) return result_or_false_int64::from_false();
    return result_or_false_int64{hits};
}

nullable_string preg_filter_string(const string& pattern, const string& replacement, const string& subject, int64 limit, int64& changed) {
    validate_limit(limit);
    changed = 0;
    capture_pattern compiled(pattern);
    if (!compiled.data) throw ValueError("preg_filter: invalid pattern");
    std::string output;
    if (!rewrite_string(compiled, replacement, subject, limit, output, changed))
        throw ValueError("preg_filter: matching failed");
    return changed ? nullable_string{owned(output)} : nullable_string{};
}

nullable_string preg_filter_string(const string& pattern, const string& replacement, const string& subject, int64 limit) {
    int64 changed;
    return preg_filter_string(pattern, replacement, subject, limit, changed);
}

nullable_string preg_filter_string(const string& pattern, const string& replacement, const string& subject) {
    return preg_filter_string(pattern, replacement, subject, -1);
}
}

namespace scpp::regex {
namespace {
// PHP initializes all declared columns. The general pattern-order API only
// emits participating columns, padding earlier matches when a column appears.
enum class matrix_order { rows, declared_columns, observed_columns };

template<class Row, class Output>
result_or_false_int64 numbered_matrix(const string& pattern, const string& subject,
    int64 offset, matrix_order order, Output& output) {
    capture_pattern compiled(pattern);
    if (!compiled.data) return result_or_false_int64::from_false();
    std::vector<Row> columns;
    if (order == matrix_order::declared_columns) {
        uint32_t groups = 0;
        pcre2_pattern_info(compiled.code.get(), PCRE2_INFO_CAPTURECOUNT, &groups);
        columns.resize(static_cast<size_t>(groups) + 1);
    }
    const auto text = bytes(subject);
    int64 hits = 0;
    const bool ok = compiled.each(text, capture_offset(offset, subject.size()), [&](int count, size_t, size_t) {
        if (order == matrix_order::rows) {
            Row row;
            for (int i = 0; i < count; ++i) row.append(owned(compiled.capture(text, i)));
            output.append(std::move(row));
        } else {
            while (columns.size() < static_cast<size_t>(count)) {
                auto& column = columns.emplace_back();
                for (int64 i = 0; i < hits; ++i) column.append(string{});
            }
            for (size_t i = 0; i < columns.size(); ++i)
                columns[i].append(i < static_cast<size_t>(count) ? owned(compiled.capture(text, static_cast<int>(i))) : string{});
        }
        ++hits;
        return true;
    });
    if (!ok) return result_or_false_int64::from_false();
    for (auto& column : columns) output.append(std::move(column));
    return result_or_false_int64{hits};
}
}
}
