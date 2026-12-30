#include "datetime_native.hpp"

#include <iostream>
#include <string_view>

static void consume(std::string_view input)
{
    const auto parsed = scpp::detail::datetime::parse_common_local(input);
    if (parsed.error)
        std::cout << parsed.error << "|-777|0\n";
    else
        std::cout << parsed.value << '\n';
}

int main(int argc, char **argv)
{
    for (int i = 1; i < argc; ++i) {
        const std::string_view input = argv[i];
        if (input == "--embedded-nul")
            consume(std::string_view{"1970-01-0\0", 10});
        else
            consume(input);
    }
}
