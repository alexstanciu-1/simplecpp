// Included after typed_captures.inc in both regex providers.
namespace scpp::regex {
namespace {
#include "capture_modes.hpp"
}
}

namespace {
result_or_false_int64 php_matches(const string& pattern, const string& subject, mixed* matches,
                                  int64 flags, int64 offset, bool all) {
    if (flags & scpp::regex::capture_modifiers) return scpp::regex::flagged_mixed_matches(pattern, subject, *matches, flags, offset, all);
    validate_match_flags(flags, all);
    auto output = mixed::container();
    capture_pattern compiled(pattern);
    int64 hits = 0;
    int widest = 0;
    auto text = bytes(subject);
    bool ok = compiled.data && compiled.each(text, capture_offset(offset, subject.size()), [&](int count, size_t, size_t) {
        ++hits;
        if (matches) {
            auto row = mixed::container();
            if (all && flags != 2) {
                for (int64 i = count; i < widest; ++i) {
                    auto column = output.read(i);
                    column.append(mixed::from_string(string{}));
                    output.set(i, std::move(column));
                }
                widest = std::max(widest, count);
            }
            capture_fields(compiled, text, count, [&](const auto& key, const string& capture) {
                auto value = mixed::from_string(capture);
                if (all && flags != 2) {
                    auto column = output.has(key) ? output.read(key) : mixed::container();
                    while (column.container_size() < hits - 1) column.append(mixed::from_string(string{}));
                    column.append(std::move(value));
                    output.set(key, std::move(column));
                } else row.set(key, std::move(value));
            });
            if (!all) output = std::move(row);
            else if (flags == 2) output.append(std::move(row));
        }
        return all;
    });
    if (matches) *matches = ok ? std::move(output) : mixed::container();
    return ok ? result_or_false_int64{hits} : result_or_false_int64::from_false();
}
}

namespace scpp::regex {
result_or_false_int64 preg_match(const string& pattern, const string& subject, mixed& matches, int64 flags, int64 offset) {
    return php_matches(pattern, subject, &matches, flags, offset, false);
}
result_or_false_int64 preg_match(const string& pattern, const string& subject, mixed& matches, int64 flags) {
    return preg_match(pattern, subject, matches, flags, 0);
}
result_or_false_int64 preg_match(const string& pattern, const string& subject, mixed& matches) {
    return preg_match(pattern, subject, matches, 0, 0);
}
result_or_false_int64 preg_match_all(const string& pattern, const string& subject, mixed& matches, int64 flags, int64 offset) {
    return php_matches(pattern, subject, &matches, flags, offset, true);
}
result_or_false_int64 preg_match_all(const string& pattern, const string& subject, mixed& matches, int64 flags) {
    return preg_match_all(pattern, subject, matches, flags, 0);
}
result_or_false_int64 preg_match_all(const string& pattern, const string& subject, mixed& matches) {
    return preg_match_all(pattern, subject, matches, 0, 0);
}
}

namespace scpp::regex {
namespace {
result_or_false_mixed select_rows(const string& pattern, const mixed& input, const string* replacement, int64 limit, int64& total) {
    validate_limit(limit);
    total = 0;
    capture_pattern compiled(pattern);
    if (!compiled.data) return result_or_false_mixed::from_false();
    auto output = mixed::container();
    if (input.kind() != boxed_kind::container) return result_or_false_mixed{std::move(output)};
    int64 position = 0, numeric_key;
    string text_key;
    mixed entry;
    const auto stop = input.iteration_limit();
    while (input.iteration_next(position, stop, numeric_key, text_key, entry)) {
        auto subject = boxed_mixed_explicit_cast_string(entry);
        if (replacement) {
            int64 changed = 0;
            std::string rewritten;
            const bool ok = rewrite_string(compiled, *replacement, subject, limit, rewritten, changed);
            total += changed;
            if (!ok) return result_or_false_mixed::from_false();
            if (!changed) continue;
            entry = mixed::from_string(owned(rewritten));
        } else {
            int count = compiled.find(bytes(subject), 0, 0);
            if (count == PCRE2_ERROR_NOMATCH) continue;
            if (count < 0) return result_or_false_mixed::from_false();
            entry = mixed::from_string(subject);
        }
        if (numeric_key < 0) output.set(text_key, entry);
        else output.set(numeric_key, entry);
    }
    return result_or_false_mixed{std::move(output)};
}
}

result_or_false_mixed preg_grep(const string& pattern, const mixed& input) {
    int64 unused;
    return select_rows(pattern, input, nullptr, -1, unused);
}
result_or_false_mixed preg_filter(const string& pattern, const string& replacement, const mixed& input, int64 limit, int64& changed) {
    return select_rows(pattern, input, &replacement, limit, changed);
}

result_or_false_mixed preg_filter(const string& pattern, const string& replacement, const mixed& input, int64 limit) {
    int64 changed;
    return preg_filter(pattern, replacement, input, limit, changed);
}
result_or_false_mixed preg_filter(const string& pattern, const string& replacement, const mixed& input) {
    return preg_filter(pattern, replacement, input, -1);
}
}
