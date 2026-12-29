#include <scpp/mixed.hpp>
#include <scpp/regex/callback_row_mixed_hash_string_int64.hpp>
#include <scpp/regex/callback_row_mixed_hash_string_string.hpp>
#include <scpp/regex/callback_row_mixed_vector_string.hpp>
#include <scpp/regex/callback_row_mixed.hpp>
#include <stdexcept>
#include <scpp/value_error.hpp>
#include <cassert>
#include <iostream>
#include <string>
#include <string_view>

using namespace scpp;
auto own(std::string_view text) {return string{text.data(), static_cast<int64>(text.size())};}
auto bytes(const string& text) {return std::string{text.data(), static_cast<std::size_t>(text.size())};}

std::string report(const mixed& slot) {
    switch (slot.kind()) {
        case boxed_kind::null: return "null";
        case boxed_kind::integer: return std::to_string(slot.get_integer());
        case boxed_kind::string: return "[" + bytes(slot.get_string()) + "]";
        case boxed_kind::container: break;
        default: assert(false);
    }
    std::string out = "{";
    int64 cursor = 0, number = 0;
    string name;
    mixed value;
    while (slot.iteration_next(cursor, slot.iteration_limit(), number, name, value)) {
        out += (number == -1 ? std::string(1, char(34)) + bytes(name) + char(34) : std::to_string(number)) + ":" + report(value) + ";";
    }
    return out + "}";
}

string render(const void*, mixed row) {
    return own(report(row));
}

string throwing(const void*, mixed row) {
    const auto text = bytes(row.read(int64{0}).get_string());
    std::cout << text;
    if (text == "b") throw std::runtime_error("boxed callback refused");
    return own("A");
}

int main() {
    using regex::replace_capture_callback;
    const auto pattern = own("/(?J)(?<z>é)(?<z>b)?(?<empty>)(?<tail>x)?/u");
    const auto subject = own("αé éb");
    int64 count = 77;
    for (const int64 flags : {0, 256, 512, 768}) {
        const auto output = replace_capture_callback(pattern, nullptr, render, subject, -1, &count, flags);
        assert(output.has_value() && count == 2);
        std::cout << flags << " " << bytes(output.value()) << "\n";
    }

    const auto unicode = own("/(?<token>é)/u");
    vector_string vector;
    vector.append(own("αé"));
    vector.append(own("éé"));
    vector.append(own(""));
    const auto vector_output = replace_capture_callback(unicode, nullptr, render, vector, 1, &count, 256);
    assert(vector_output.has_value() && count == 2);
    for (int64 i = 0; i < vector_output.value().size(); ++i)
        std::cout << "vector " << i << ":" << bytes(vector_output.value().at(i)) << "\n";

    hash_string_int64 integers;
    integers.set(int64{-7}, own("xé"));
    integers.set(int64{2}, own("x"));
    integers.set(int64{31}, own("éé"));
    const auto int_output = replace_capture_callback(unicode, nullptr, render, integers, 1, &count, 512);
    assert(int_output.has_value() && count == 2);
    int64 cursor = 0, number = 0;
    string value;
    while (int_output.value().iteration_next(cursor, int_output.value().iteration_limit(), number, value))
        std::cout << "ints " << number << ":" << bytes(value) << "\n";

    hash_string_string names;
    names.set(own("z"), own("xé"));
    names.set(own("skip"), own("x"));
    names.set(own("a"), own("éé"));
    const auto name_output = replace_capture_callback(unicode, nullptr, render, names, 1, &count, 768);
    assert(name_output.has_value() && count == 2);
    cursor = 0;
    string key;
    while (name_output.value().iteration_next(cursor, name_output.value().iteration_limit(), key, value))
        std::cout << "names " << bytes(key) << ":" << bytes(value) << "\n";

    count = 77;
    assert(!replace_capture_callback(own("/[/"), nullptr, render, own("ab"), -1, &count, 0).has_value() && count == 0);
    vector_string late;
    late.append(own("aa"));
    late.append(own("abbbbbbbbbbbbbbbbbbbbbbbbbb!"));
    late.append(own("aaaa"));
    const auto partial = own("/(*LIMIT_MATCH=100)(*NO_AUTO_POSSESS)(*NO_START_OPT)(a|(b+)+$)/");
    assert(!replace_capture_callback(partial, nullptr, render, late, -1, &count, 768).has_value() && count == 3);

    hash_string_string throw_inputs;
    throw_inputs.set(own("first"), own("aa"));
    throw_inputs.set(own("second"), own("ab"));
    throw_inputs.set(own("unused"), own("a"));
    count = 77;
    try {
        (void)replace_capture_callback(own("/[ab]/"), nullptr, throwing, throw_inputs, -1, &count, 0);
        assert(false);
    } catch (const std::runtime_error& error) {
        assert(std::string_view(error.what()) == "boxed callback refused" && count == 4);
        std::cout << " thrown " << count << "\n";
    }

    count = 77;
    try {
        (void)replace_capture_callback(own("/[/"), nullptr, throwing, own("ab"), 0, &count, 769);
        assert(false);
    } catch (const ValueError& error) {
        assert(std::string_view(error.what()) == "unsupported regex callback capture flags" && count == 77);
    }
}
