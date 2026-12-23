// Included after rows.inc by the production module and the standalone provider.
namespace scpp { class mixed; }
namespace {
string capture_key(int64 number) { return owned(std::to_string(number)); }
template<class Field>
void capture_fields(const capture_pattern& pattern, std::string_view subject, int count, Field field) {
    for (int i = 0; i < count; ++i)
        field(static_cast<int64>(i), owned(pattern.capture(subject, i)));
    uint32_t names = 0, stride = 0;
    PCRE2_SPTR table = nullptr;
    pcre2_pattern_info(pattern.code.get(), PCRE2_INFO_NAMECOUNT, &names);
    pcre2_pattern_info(pattern.code.get(), PCRE2_INFO_NAMEENTRYSIZE, &stride);
    pcre2_pattern_info(pattern.code.get(), PCRE2_INFO_NAMETABLE, &table);
    for (uint32_t i = 0; i < names; ++i) {
        const auto* entry = table + i * stride;
        const int group = entry[0] * 256 + entry[1];
        field(string{reinterpret_cast<const char*>(entry + 2)},
            group < count ? owned(pattern.capture(subject, group)) : string{});
    }
}

const string& capture_key(const string& name) { return name; }

template<class Map>
Map make_named_row(const capture_pattern& compiled, std::string_view text, int count) {
    Map row;
    capture_fields(compiled, text, count, [&](const auto& key, string value) {
        row.set(capture_key(key), std::move(value));
    });
    return row;
}
}

namespace scpp::regex {
namespace {
constexpr int capture_offsets = 256;
constexpr int unmatched_as_null = 512;
constexpr int capture_modifiers = capture_offsets | unmatched_as_null;
// PCRE2 lists names alphabetically. PHP visits each name immediately before its group number.
std::vector<string> names_by_group(const capture_pattern& compiled) {
    uint32_t groups = 0, names = 0, stride = 0;
    PCRE2_SPTR table = nullptr;
    pcre2_pattern_info(compiled.code.get(), PCRE2_INFO_CAPTURECOUNT, &groups);
    pcre2_pattern_info(compiled.code.get(), PCRE2_INFO_NAMECOUNT, &names);
    pcre2_pattern_info(compiled.code.get(), PCRE2_INFO_NAMEENTRYSIZE, &stride);
    pcre2_pattern_info(compiled.code.get(), PCRE2_INFO_NAMETABLE, &table);
    std::vector<string> result(groups + 1);
    for (uint32_t i = 0; i < names; ++i) {
        const auto* entry = table + i * stride;
        result[entry[0] * 256 + entry[1]] = string{reinterpret_cast<const char*>(entry + 2)};
    }
    return result;
}

enum class capture_order { single, rows, columns, both };

template<class Container>
Container capture_container() {
    if constexpr (std::is_same_v<Container, mixed>) return Container::container();
    else return {};
}

template<int Flags, class Cell>
Cell capture_value(std::string_view subject, const PCRE2_SIZE* bounds) {
    const bool present = bounds && bounds[0] != PCRE2_UNSET;
    const int64 start = present ? static_cast<int64>(bounds[0]) : -1;
    string text = present ? owned(subject.substr(bounds[0], bounds[1] - bounds[0])) : string{};
    if constexpr (std::is_same_v<Cell, mixed>) {
        Cell value = present || !(Flags & unmatched_as_null) ? Cell::from_string(text) : Cell{};
        if constexpr (!(Flags & capture_offsets)) return value;
        auto pair = Cell::container();
        pair.append(std::move(value));
        pair.append(Cell::from_integer(start));
        return pair;
    } else if constexpr (std::is_same_v<Cell, string>) {
        return text;
    } else if constexpr (Flags & capture_offsets) {
        return Cell{std::move(text), start};
    } else {
        return present ? nullable_string{std::move(text)} : nullable_string{};
    }
}

template<bool Named, class Output, class Value>
void write_capture(Output& out, int64 index, const std::vector<string>& names, bool participating, Value value) {
    if constexpr (Named) {
        const auto& name = names[index];
        if (name.size() && (participating || !out.has(name))) out.set(name, value);
        if constexpr (std::is_same_v<Output, mixed>) out.set(index, std::move(value));
        else out.set(capture_key(index), std::move(value));
    } else out.append(std::move(value));
}

template<capture_order Order, bool Named, int Flags, class Cell, class Row, class Column, class Output>
result_or_false_int64 collect_flagged(const string& pattern, const string& subject, Output& matches, int64 flags, int64 offset) {
    const int64 order = flags & ~capture_modifiers;
    if ((flags & capture_modifiers) != Flags) throw ValueError("capture flags do not match the output type");
    validate_match_flags(order, Order != capture_order::single);
    if constexpr (Order == capture_order::both) {
        if (order == 2) return collect_flagged<capture_order::rows, Named, Flags, Cell, Row, Column>(pattern, subject, matches, flags, offset);
        return collect_flagged<capture_order::columns, Named, Flags, Cell, Row, Column>(pattern, subject, matches, flags, offset);
    } else {
        if constexpr (Order == capture_order::rows)
            if (order != 2) throw ValueError("capture rows require PREG_SET_ORDER");
        if constexpr (Order == capture_order::columns)
            if (order == 2) throw ValueError("capture columns require PREG_PATTERN_ORDER");
        auto empty_output = [&]() {
            if constexpr (requires { matches.fresh(); }) return matches.fresh();
            else return capture_container<Output>();
        };
        capture_pattern compiled(pattern);
        if (compiled.data) {
            const auto names = Named ? names_by_group(compiled) : std::vector<string>{};
            const size_t groups = pcre2_get_ovector_count(compiled.data.get());
            auto output = empty_output();
            std::vector<Column> columns;
            if constexpr (Order == capture_order::columns) {
                columns.reserve(groups);
                for (size_t i = 0; i < groups; ++i) columns.push_back(capture_container<Column>());
            }
            const auto text = bytes(subject);
            int64 hits = 0;
            const bool ok = compiled.each(text, capture_offset(offset, subject.size()), [&](int count, size_t, size_t) {
                const auto* pairs = pcre2_get_ovector_pointer(compiled.data.get());
                const auto width = (Flags & unmatched_as_null) || Order == capture_order::columns ? groups : static_cast<size_t>(count);
                Row row;
                if constexpr (Order != capture_order::columns) row = capture_container<Row>();
                for (size_t i = 0; i < width; ++i) {
                    const auto* bounds = i < static_cast<size_t>(count) ? pairs + 2 * i : nullptr;
                    auto cell = capture_value<Flags, Cell>(text, bounds);
                    if constexpr (Order == capture_order::columns) columns[i].append(std::move(cell));
                    else write_capture<Named>(row, i, names, bounds && bounds[0] != PCRE2_UNSET, std::move(cell));
                }
                if constexpr (Order == capture_order::single) output = std::move(row);
                if constexpr (Order == capture_order::rows) output.append(std::move(row));
                ++hits;
                return Order != capture_order::single;
            });
            if (ok) {
                if constexpr (Order == capture_order::columns) {
                    for (size_t i = 0; i < columns.size(); ++i)
                        write_capture<Named>(output, i, names, true, std::move(columns[i]));
                }
                matches = std::move(output);
                return result_or_false_int64{hits};
            }
        }
        matches = empty_output();
        return result_or_false_int64::from_false();
    }
}
}
}
