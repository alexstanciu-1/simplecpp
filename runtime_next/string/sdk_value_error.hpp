#pragma once
#include <cstdint>

extern "C" [[noreturn]] void scpp_sdk_value_error(const char*, std::int64_t, std::int64_t, const char*);

namespace scpp { struct exception; }
extern "C" [[noreturn]] void scpp_sdk_exception_value_error(const scpp::exception*);
