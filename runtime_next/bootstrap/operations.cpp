#include <scpp/entry.hpp>
#include <scpp/output.hpp>
#include "integer_error.hpp"
extern "C" int scpp_scalar_exit(std::int64_t value) { return scpp::entry_exit_checked(value); }
extern "C" void scpp_output_int(std::int64_t value) { scpp::echo_int(value); }
