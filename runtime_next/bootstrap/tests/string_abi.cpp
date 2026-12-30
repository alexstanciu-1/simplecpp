// Drive all 20 roles through the installed client, independent of application emission.
#include <string.hpp>
#include <scpp/detail/buffer_boot.hpp>
#include <cassert>
#include <utility>
using namespace std::literals;

int main() {
    static_assert(sizeof(sdk::string) == 24 && alignof(sdk::string) == 8);
    sdk::string a;
    assert(a.size() == 0 && a.data()[0] == 0);
    sdk::string b("ab\0c"sv);
    a.append(b);
    a.push(255);
    assert(a.read(4) == 255);
    a.write(0, 'b');
    auto c = a;
    c.reserve(65);
    c.append(c, 1, 3);
    assert(c.view() == "bb\0c\xff" "b\0c"sv && c.compare(a) > 0);
    sdk::string d("01234567890123456789"sv, "12"sv);
    d.append_literal("3", 1);
    assert(d.view() == "01234567890123456789123"sv && d.data()[23] == 0);
    d.append(d);
    assert(d.size() == 46 && d.read(23) == '0');
    d.truncate(22);
    assert(d.size() == 22 && d.data()[22] == 0);
    a = d;
    b = std::move(a);
    auto e = std::move(b);
    assert(e.compare(d) == 0);
    e.clear();
    assert(e.size() == 0 && d.size() == 22);
    try {
        e.read(0);
        return 1;
    } catch (const scpp_boot::failure& f) {
        assert(f.line > 0 && f.file && std::string_view(f.message, f.length) == "text index");
    }
}
