#include <scpp/mixed.hpp>
#include <scpp/regex/callback_row_mixed_hash_string_int64.hpp>
#include <scpp/regex/callback_row_mixed_hash_string_string.hpp>
#include <scpp/regex/callback_row_mixed_vector_string.hpp>
#include <scpp/value_error.hpp>

#include <cassert>
#include <functional>
#include <iostream>
#include <stdexcept>
#include <string>
#include <string_view>
#include <vector>

using namespace scpp;

struct CallbackTable {
    using Function = std::function<string(mixed)>;
    struct iteration_output { Function value; };
    std::vector<std::pair<string, Function>> entries;

    int64 iteration_limit() const { return static_cast<int64>(entries.size()); }

    bool iteration_next(int64& position, int64 stop, string& key, iteration_output& output) const {
        if (position == stop) return false;
        key = entries[position].first;
        output.value = entries[position].second;
        ++position;
        return true;
    }
};

using scpp_hash_functionZ3cstringZ28mixedZ29Z3e_by_string = CallbackTable;

result_or_false_string run_table(const CallbackTable& table, const string& subject, int64 limit, int64& count, int64 flags) {
#include "table_scalar.inc"
}
result_or_false_vector_string run_table(const CallbackTable& table, const vector_string& subject, int64 limit, int64& count, int64 flags) {
#include "table_vector.inc"
}
result_or_false_hash_string_int64 run_table(const CallbackTable& table, const hash_string_int64& subject, int64 limit, int64& count, int64 flags) {
#include "table_int_keys.inc"
}
result_or_false_hash_string_string run_table(const CallbackTable& table, const hash_string_string& subject, int64 limit, int64& count, int64 flags) {
#include "table_string_keys.inc"
}

auto own(std::string_view text) { return string{text.data(), static_cast<int64>(text.size())}; }
auto bytes(const string& text) { return std::string{text.data(), static_cast<std::size_t>(text.size())}; }

template<class Key, class Hash>
void print_hash(const Hash& values, std::string_view label) {
    int64 position = 0;
    Key key;
    string value;
    while (values.iteration_next(position, values.iteration_limit(), key, value)) {
        auto print_key = [](const auto& cell) {
            if constexpr (std::is_same_v<Key, int64>) return std::to_string(cell);
            else return bytes(cell);
        };
        std::cout << label << " " << print_key(key) << ":" << bytes(value) << "\n";
    }
}

string step(std::string& log, mixed row) {
    const auto text = bytes(row.read(int64{0}).get_string());
    log += text;
    if (text == "a") return own("A");
    if (text == "b") return own("B");
    if (text == "A") return own("X");
    if (text == "B") return own("Y");
    return own(text);
}

string offset_step(const void*, mixed row) {
    const auto full = row.read(int64{0});
    if (bytes(full.read(int64{0}).get_string()) == "é") return own("αx");
    const auto tail = row.read(own("tail"));
    assert(tail.read(int64{0}).kind() == boxed_kind::null && tail.read(int64{1}).get_integer() == -1);
    return own(std::to_string(full.read(int64{1}).get_integer()) + "none");
}

string mode_step(const void*, mixed row) {
    const auto full = row.read(int64{0});
    const auto tail = row.read(own("tail"));
    if (full.kind() == boxed_kind::string) return own(tail.kind() == boxed_kind::null ? "null" : "empty");
    const auto absent = tail.read(int64{0}).kind() == boxed_kind::null ? "null" : "empty";
    return own(std::to_string(full.read(int64{1}).get_integer()) + ":" + absent);
}

struct Trace {
    std::string log;
    int64 observed = 97;
};

string ordered_step(const void* context, mixed row) {
    return step(static_cast<Trace*>(const_cast<void*>(context))->log, std::move(row));
}

string throwing_step(const void* context, mixed row) {
    auto& trace = *static_cast<Trace*>(const_cast<void*>(context));
    const auto text = bytes(row.read(int64{0}).get_string());
    trace.log += text;
    trace.observed = 81;
    if (text == "B") throw std::runtime_error("boxed callback refused");
    return own(text == "a" ? "A" : "B");
}

int main() {
    using regex::replace_capture_callback;
    Trace trace;
    const auto callback = [&](mixed row) { return ordered_step(&trace, std::move(row)); };
    vector_string patterns;
    patterns.append(own("/[ab]/"));
    patterns.append(own("/[AB]/"));
    CallbackTable table{{{own("/[ab]/"), callback}, {own("/[AB]/"), callback}}};
    vector_string values;
    values.append(own("aa"));
    values.append(own("bb"));
    values.append(own("q"));

    int64 count = 1;
    auto packed = replace_capture_callback(patterns, &trace, ordered_step, values, count, &count, 0);
    assert(packed.has_value() && count == 4 && trace.log == "aAbB");
    assert(bytes(packed.value().at(0)) == "Xa" && bytes(packed.value().at(1)) == "Yb" && bytes(packed.value().at(2)) == "q");
    std::cout << "ordered vector " << trace.log << ":" << count << "\n";

    trace.log.clear();
    count = 1;
    packed = run_table(table, values, count, count, 0);
    assert(packed.has_value() && count == 4 && trace.log == "abAB");
    assert(bytes(packed.value().at(0)) == "Xa" && bytes(packed.value().at(1)) == "Yb" && bytes(packed.value().at(2)) == "q");
    std::cout << "table vector " << trace.log << ":" << count << "\n";

    hash_string_int64 ints;
    ints.set(int64{-3}, own("aa"));
    ints.set(int64{8}, own("bb"));
    ints.set(int64{1}, own("q"));
    hash_string_int64 indexed_rules;
    indexed_rules.set(int64{70}, own("/[ab]/"));
    indexed_rules.set(int64{2}, own("/[AB]/"));
    auto indexed = replace_capture_callback(indexed_rules, &trace, ordered_step, ints, 1, &count, 0);
    assert(indexed.has_value() && count == 4);
    print_hash<int64>(indexed.value(), "ordered int");
    indexed = run_table(table, ints, 1, count, 0);
    assert(indexed.has_value() && count == 4);
    print_hash<int64>(indexed.value(), "table int");

    hash_string_string keys;
    keys.set(own("z"), own("aa"));
    keys.set(own("a"), own("bb"));
    keys.set(own("q"), own(""));
    hash_string_string keyed_rules;
    keyed_rules.set(own("z"), own("/[ab]/"));
    keyed_rules.set(own("a"), own("/[AB]/"));
    auto keyed = replace_capture_callback(keyed_rules, &trace, ordered_step, keys, 1, &count, 0);
    assert(keyed.has_value() && count == 4);
    print_hash<string>(keyed.value(), "ordered key");
    keyed = run_table(table, keys, 1, count, 0);
    assert(keyed.has_value() && count == 4);
    print_hash<string>(keyed.value(), "table key");

    const auto probe = own("/(?<token>a)(?<tail>x)?()/");
    vector_string probe_rules;
    probe_rules.append(probe);
    const CallbackTable probe_table{{{probe, [](mixed row) { return mode_step(nullptr, std::move(row)); }}}};
    for (const int64 flags : {0, 256, 512, 768}) {
        const auto from_rules = replace_capture_callback(probe_rules, nullptr, mode_step, own("_a"), -1, &count, flags);
        assert(from_rules.has_value() && count == 1);
        std::cout << "ordered flags " << flags << ":" << bytes(from_rules.value()) << "\n";
        const auto from_table = run_table(probe_table, own("_a"), -1, count, flags);
        assert(from_table.has_value() && count == 1);
        std::cout << "table flags " << flags << ":" << bytes(from_table.value()) << "\n";
    }

    hash_string_string utf_rules;
    utf_rules.set(own("first"), own("/(?<original>é)(?<old_tail>q)?/u"));
    utf_rules.set(own("second"), own("/(x)(?<tail>r)?/u"));
    const auto offsets = [](mixed row) { return offset_step(nullptr, std::move(row)); };
    const CallbackTable utf_table{{
        {own("/(?<original>é)(?<old_tail>q)?/u"), offsets}, {own("/(x)(?<tail>r)?/u"), offsets},
    }};
    auto text = replace_capture_callback(utf_rules, nullptr, offset_step, own("πé"), -1, &count, 768);
    assert(text.has_value() && count == 2 && bytes(text.value()) == "πα4none");
    text = run_table(utf_table, own("πé"), -1, count, 768);
    assert(text.has_value() && count == 2 && bytes(text.value()) == "πα4none");
    std::cout << "utf " << bytes(text.value()) << ":" << count << "\n";

    vector_string invalid;
    invalid.append(own("/[ab]/"));
    invalid.append(own("/[/"));
    invalid.append(own("/[AB]/"));
    const CallbackTable invalid_table{{{own("/[ab]/"), callback}, {own("/[/"), callback}}};
    trace.log.clear();
    count = 97;
    text = replace_capture_callback(invalid, &trace, ordered_step, own("ab"), -1, &count, 0);
    assert(!text.has_value() && count == 2 && trace.log == "ab");
    std::cout << "ordered invalid " << trace.log << ":" << count << "\n";
    trace.log.clear();
    count = 97;
    text = run_table(invalid_table, own("ab"), -1, count, 0);
    assert(!text.has_value() && count == 97 && trace.log == "ab");
    std::cout << "table invalid " << trace.log << ":" << count << "\n";

    assert(!replace_capture_callback(invalid, &trace, ordered_step, vector_string{}, 0, &count, 0).has_value() && count == 0);
    count = 97;
    assert(!run_table(invalid_table, vector_string{}, 0, count, 0).has_value() && count == 97);

    const auto limit_pattern = own("/(*LIMIT_MATCH=100)(*NO_AUTO_POSSESS)(*NO_START_OPT)(a|(b+)+$)/");
    vector_string late;
    late.append(own("aa"));
    late.append(own("abbbbbbbbbbbbbbbbbbbbbbbbbb!"));
    vector_string partial;
    partial.append(own("/z/"));
    partial.append(limit_pattern);
    const CallbackTable partial_table{{{own("/z/"), callback}, {limit_pattern, callback}}};
    assert(!replace_capture_callback(partial, &trace, ordered_step, late, -1, &count, 0).has_value() && count == 3);
    count = 97;
    assert(!run_table(partial_table, late, -1, count, 0).has_value() && count == 97);

    trace.log.clear();
    trace.observed = 97;
    try {
        (void)replace_capture_callback(patterns, &trace, throwing_step, keys, 1, &trace.observed, 0);
        assert(false);
    } catch (const std::runtime_error& error) {
        assert(std::string_view(error.what()) == "boxed callback refused" && trace.observed == 4 && trace.log == "aAbB");
        std::cout << "ordered throw " << trace.log << ":" << trace.observed << "\n";
    }

    trace.log.clear();
    count = 97;
    trace.observed = 97;
    const auto failing_callback = [&](mixed row) { return throwing_step(&trace, std::move(row)); };
    const CallbackTable throwing{{{own("/[ab]/"), callback}, {own("/[AB]/"), failing_callback}}};
    try {
        (void)run_table(throwing, keys, 1, count, 0);
        assert(false);
    } catch (const std::runtime_error& error) {
        assert(std::string_view(error.what()) == "boxed callback refused" && count == 97 && trace.observed == 81 && trace.log == "abAB");
        std::cout << "table throw " << trace.log << ":" << count << "\n";
    }
    trace.log.clear();
    trace.observed = 97;
    try {
        (void)run_table(throwing, keys, 1, trace.observed, 0);
        assert(false);
    } catch (const std::runtime_error&) {
        assert(trace.observed == 81 && trace.log == "abAB");
    }

    const auto empty = run_table(CallbackTable{}, own("same"), -1, count, 768);
    assert(empty.has_value() && bytes(empty.value()) == "same" && count == 0);
    const auto no_rules = replace_capture_callback(vector_string{}, &trace, ordered_step, own("same"), -1, &count, 768);
    assert(no_rules.has_value() && bytes(no_rules.value()) == "same" && count == 0);
    count = 97;
    try {
        (void)run_table(CallbackTable{}, own("same"), -1, count, 1);
        assert(false);
    } catch (const ValueError& error) {
        assert(std::string_view(error.what()) == "capture flags do not match callback row" && count == 97);
    }
    try {
        (void)replace_capture_callback(vector_string{}, &trace, ordered_step, own("same"), -1, &count, 1);
        assert(false);
    } catch (const ValueError& error) {
        assert(std::string_view(error.what()) == "unsupported regex callback capture flags" && count == 97);
    }
}
