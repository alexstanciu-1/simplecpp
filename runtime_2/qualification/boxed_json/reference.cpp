#include <scpp/json.hpp>
#include <bit>
#include <cstdint>
#include <exception>
#include <iostream>
#include <string>
#include <string_view>

using namespace scpp;

static std::string_view bytes(const string& value)
{
    return {value.data(), static_cast<std::size_t>(value.size())};
}

static void render_string(const string& value)
{
    std::cout << 'S';
    for (unsigned char byte : bytes(value)) std::cout << static_cast<int>(byte) << ',';
    std::cout << ';';
}

template<class Box> static void render(const Box& value)
{
    switch (value.kind()) {
        case boxed_kind::null: std::cout << "N;"; return;
        case boxed_kind::boolean: std::cout << 'B' << static_cast<bool>(value.get_boolean()) << ';'; return;
        case boxed_kind::integer: std::cout << 'I' << static_cast<std::int64_t>(value.get_integer()) << ';'; return;
        case boxed_kind::floating:
            std::cout << 'F' << std::bit_cast<std::int64_t>(static_cast<double>(value.get_floating())) << ';';
            return;
        case boxed_kind::string: render_string(value.get_string()); return;
        case boxed_kind::container: break;
        case boxed_kind::tuple: std::terminate();
    }
    std::cout << (value.is_json_array() ? "A[" : (value.is_json_object() ? "O[" : "T["));
    int64 cursor{0LL}, index{0LL};
    string key;
    Box item;
    const auto limit = value.iteration_limit();
    while (value.iteration_next(cursor, limit, index, key, item)) {
        if (index >= int64{0LL}) std::cout << 'I' << static_cast<std::int64_t>(index) << ';';
        else render_string(key);
        render(item);
    }
    std::cout << ']';
}

int main(int argc, char **argv)
{
    if (argc < 2) return 2;
#ifdef QUALIFY_DYNAMIC
    using Box = dynamic;
    const auto result = json::decode(string{argv[1]});
#else
    using Box = mixed;
    const auto result = json::decode_mixed(string{argv[1]});
#endif
    auto value = Box::from_string(string{"prior"});
    if (result.has_value()) value = result.value();
    else {
        const auto error = result.error();
        if (!bytes(error.get_file()).empty() || error.get_line() != int64{0LL}) std::cout << "unexpected origin:";
        std::cout << bytes(error.get_message()) << '|';
    }
    try {
        if (argc > 2) {
            const std::string_view mode = argv[2];
            auto copy = value;
            const auto update = Box::from_integer(int64{91LL});
            if (mode == "copy") copy.source_set(boxed_key(int64{0LL}), update);
            else if (mode == "text") copy.source_set(boxed_key(string{"0"}), update);
            else if (mode == "sparse") copy.source_set(boxed_key(int64{8LL}), update);
            else if (mode == "wide-text") copy.source_set(boxed_key(string{"4294967295"}), update);
            else if (mode == "nested") {
                auto child = copy.source_read(boxed_key(string{"nested"}));
                child.source_set(boxed_key(int64{0LL}), update);
            }
            render(copy);
            std::cout << '|';
        }
    } catch (const scpp::exception& error) {
        std::cerr << bytes(error.get_message()) << '\n';
        return 1;
    } catch (const std::exception& error) {
        std::cerr << error.what() << '\n';
        return 1;
    }
    render(value);
}
