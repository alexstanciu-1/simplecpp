#pragma once
#include <cstdint>
#include <limits>
#define SCPP_REQUIRE_ENTRY_TARGET(digits_) static_assert(std::numeric_limits<int>::digits == (digits_))
namespace scpp {
int entry_exit_checked(std::int64_t);
int run_entry_with_exceptions(int (*)(), int, char**);
}
