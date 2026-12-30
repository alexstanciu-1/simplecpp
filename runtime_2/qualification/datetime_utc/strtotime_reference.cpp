#include "datetime_native.hpp"

#include <cstdint>
#include <cstdlib>
#include <iostream>
#include <string_view>

int main(int argc, char **argv)
{
    if (argc != 4) return 2;
    std::string_view text = argv[1];
    if (text == "{NUL}") text = std::string_view{"1970-01-01\0garbage", 18};
    if (text == "{leading-NUL}") text = std::string_view{"\0001970-01-01", 11};
    const std::int64_t base = std::string_view{argv[2]} == "present"
        ? std::strtoll(argv[3], nullptr, 10) : scpp::detail::datetime::now_unix_seconds();
    const auto parsed = scpp::detail::datetime::php_strtotime(text, base);
    if (parsed.error)
        std::cout << "false|-777";
    else
        std::cout << "true|" << parsed.value;
}
