#include <scpp/conversions.hpp>
#include <scpp/entry.hpp>
#include "../string/boot.hpp"
#include <scpp/output.hpp>
#include <charconv>
#include <cstdio>
#include <stdexcept>

namespace scpp {
std::uint8_t checked_int64_to_uint8(std::int64_t value) {
    if (static_cast<std::uint64_t>(value) > UINT8_MAX)
        throw std::out_of_range("integer_cast_out_of_range");
    return static_cast<std::uint8_t>(value);
}

int entry_exit_checked(std::int64_t value) {
    if (value < std::numeric_limits<int>::min() || value > std::numeric_limits<int>::max())
        throw std::out_of_range("Entry return is outside native int range");
    return static_cast<int>(value);
}

int run_entry_with_exceptions(int (*entry)(), int, char**) {
    try {
        return entry();
    } catch (const scpp_boot::failure& failure) {
        if (failure.file && failure.line > 0)
            std::fprintf(stderr, "%s:%lld: ", failure.file, static_cast<long long>(failure.line));
        std::fwrite(failure.message, 1, failure.length, stderr);
        std::fputc('\n', stderr);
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

namespace scpp {
[[noreturn]] void throw_invalid_object_cast() { throw std::runtime_error("invalid_object_cast"); }
[[noreturn]] void throw_empty_owner() { throw std::runtime_error("ownership_empty_access"); }
}
