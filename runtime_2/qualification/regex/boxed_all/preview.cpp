#include <scpp/mixed.hpp>
#include <scpp/regex/preg_match_all.hpp>
#include <scpp/value_error.hpp>
#include <cassert>
#include <iostream>
#include <string>
#include <string_view>

using namespace scpp;
using regex::preg_match_all;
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

int main() {
    const auto pattern = own("/(?J)(?<z>a)(?<z>b)?(?<empty>)?(?<tail>c)?/");
    const auto subject = own("_a ab ac");
    mixed row;
    for (const int64 modifier : {0, 256, 512, 768}) {
        for (const int64 order : {0, 1, 2}) {
            const auto flags = modifier | order;
            const auto count = preg_match_all(pattern, subject, row, flags, 1);
            assert(count.has_value() && count.value() == 3);
            std::cout << flags << " " << report(row) << "\n";
            const auto miss = preg_match_all(own("/(?<absent>z)/"), own("ab"), row, flags);
            assert(miss.has_value() && miss.value() == 0);
            std::cout << "miss " << flags << " " << report(row) << "\n";
        }
    }

    auto count = preg_match_all(own("/(?:(a)|(?<late>b))/"), own("abba"), row);
    assert(count.has_value() && count.value() == 4);
    std::cout << "late " << report(row) << "\n";
    count = preg_match_all(own("/(?<mark>(?:|é))/u"), own("ñé"), row, 258, -2);
    assert(count.has_value() && count.value() == 3);
    std::cout << "utf " << report(row) << "\n";

    const auto binary = own(std::string_view{"a\0a", 3});
    count = preg_match_all(own("/./"), binary, row, 2);
    assert(count.has_value() && count.value() == 3);
    assert(bytes(row.read(int64{1}).read(int64{0}).get_string()) == std::string(1, '\0'));

    assert(!preg_match_all(own("/./u"), own("ñé"), row, 256, 1).has_value() && row.container_size() == 0);
    const auto limit_pattern = own("/(*LIMIT_MATCH=100)(*NO_AUTO_POSSESS)(*NO_START_OPT)(a|(b+)+$)/");
    const auto limit_subject = own("abbbbbbbbbbbbbbbbbbbbbbbbbb!");
    row = mixed::from_string(own("prior"));
    assert(!preg_match_all(limit_pattern, limit_subject, row, 514).has_value() && row.container_size() == 0);
    assert(!preg_match_all(own("/[/"), own("bad"), row).has_value() && row.container_size() == 0);

    count = preg_match_all(pattern, subject);
    assert(count.has_value() && count.value() == 3);
    count = preg_match_all(own("/(?<mark>(?:|é))/u"), own("ñé"));
    assert(count.has_value() && count.value() == 4);
    count = preg_match_all(own("/z/"), own("a"));
    assert(count.has_value() && count.value() == 0);
    assert(!preg_match_all(limit_pattern, limit_subject).has_value());
    assert(!preg_match_all(own("/[/"), own("bad")).has_value());

    row = mixed::from_string(own("prior"));
    bool invalid = false;
    try {
        (void)preg_match_all(own("/[/"), own("bad"), row, 771, 7);
    } catch (const ValueError& error) {
        invalid = true;
        assert(std::string_view(error.what()) == "unsupported match flags");
    }
    assert(invalid && report(row) == "[prior]");
}
