#pragma once
#include <cstddef>
#include <cstdint>
namespace scpp {
class string;
void echo_int(std::int64_t);
void echo_bytes(const char*, std::size_t);
void echo_string(const string&);
}
