#include <scpp/entry.hpp>
#include <scpp/output.hpp>
#include <charconv>
#include <cstdio>
#include <stdexcept>

namespace scpp {
int entry_exit_checked(std::int64_t value) {
    if (value < std::numeric_limits<int>::min() || value > std::numeric_limits<int>::max())
        throw std::out_of_range("Entry return is outside native int range");
    return static_cast<int>(value);
}

int run_entry_with_exceptions(int (*entry)(), int, char**) {
    try {
        return entry();
    } catch (const std::bad_alloc&) {
        std::fputs("allocation failed\n", stderr);
    } catch (const std::exception& failure) {
        std::fprintf(stderr, "%s\n", failure.what());
    }
    return 1;
}

void echo_int(std::int64_t value) {
    char digits[std::numeric_limits<std::int64_t>::digits10 + 2];
    auto end = std::to_chars(digits, digits + sizeof digits, value).ptr;
    std::fwrite(digits, 1, end - digits, stdout);
}
}
