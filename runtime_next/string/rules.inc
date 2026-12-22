// The two ordered input sequences consume values only. Subject keys are
// independent, even when the rules or replacements also came from maps.
#include <regex/rules.inc>

namespace {
auto ordered_rules(const void* patterns, const void* replacements, scpp::int64 many, scpp::int64 limit) {
    scpp::sdk_detail::string_list list(patterns);
    if (many) return scpp::regex::make_rules(list, scpp::sdk_detail::string_list(replacements), limit);
    return scpp::regex::make_rules(list, input_text(replacements), limit);
}

template<bool Filter, class Result, class Input>
void scalar_rules(void* out, const void* patterns, const void* replacements, scpp::int64 many,
                  const void* subject, scpp::int64 limit, void* count) {
    scpp::int64 discarded;
    auto& total = count ? *static_cast<scpp::int64*>(count) : discarded;
    *static_cast<Result*>(out) = scpp::regex::apply_scalar_rules<Filter, Result>(
        ordered_rules(patterns, replacements, many, limit), *static_cast<const Input*>(subject), limit, total);
}

template<class Key>
void map_rules(void* present, void* k, void* v, void* h, void* b, const void* patterns, const void* replacements,
               scpp::int64 many, const void* keys, const void* items, scpp::int64 limit, void* count, scpp::int64 filter) {
    scpp::sdk_detail::staged_map<scpp::string, Key> output;
    scpp::int64 discarded;
    auto& total = count ? *static_cast<scpp::int64*>(count) : discarded;
    auto apply = [&]<bool Filter>() {
        return scpp::regex::apply_rule_values<Filter, Key>(ordered_rules(patterns, replacements, many, limit),
            scpp::sdk_detail::keyed_strings<Key>(keys, items), limit, total,
            [&](const Key& key, const scpp::string& value) { output.put(key, value); });
    };
    const bool success = filter ? apply.template operator()<true>() : apply.template operator()<false>();
    if (success) output.replace(k, v, h, b);
    *static_cast<scpp::int64*>(present) = success;
}
}

extern "C" void scpp_rules_filter(void* out, const void* patterns, const void* replacements, scpp::int64 many,
    const void* subject, scpp::int64 limit, void* count) {
    scalar_rules<true, scpp::nullable_string, scpp::string>(out, patterns, replacements, many, subject, limit, count);
}
extern "C" void scpp_rules_replace(void* out, const void* patterns, const void* replacements, scpp::int64 many,
    const void* subject, scpp::int64 limit, void* count) {
    scalar_rules<false, scpp::result_or_false_string, scpp::string>(out, patterns, replacements, many, subject, limit, count);
}
extern "C" void scpp_rules_list(void* present, void* values, void*, const void* patterns, const void* replacements,
    scpp::int64 many, const void* items, scpp::int64 limit, void* count) {
    scpp::sdk_detail::string_rows row;
    scpp::int64 discarded;
    auto& total = count ? *static_cast<scpp::int64*>(count) : discarded;
    row.finish(present, values, scpp::regex::apply_rule_values<false, scpp::int64>(
        ordered_rules(patterns, replacements, many, limit), scpp::sdk_detail::string_list(items), limit, total,
        [&](scpp::int64, scpp::string value) { row.append(std::move(value)); }));
}
