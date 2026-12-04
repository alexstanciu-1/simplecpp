// Generated from completed source-owned bodies.
#include <scpp/cli/arguments.hpp>
#include <scpp/core/scalars.hpp>
#include <scpp/string/type.hpp>
#include <scpp/vectors.hpp>
#include "74142ac4b786ca17afa5d353f4ea229eca78418349bfbd4249c650b9e8338bc6.hpp"
namespace App {
::scpp::string requested_rate_()
{
	[[maybe_unused]] scpp::vector_string var_args_0 = ::scpp::cli::arguments();
	if (([&]() -> scpp::bool_t { const auto binary_left = (var_args_0).size(); const auto binary_right = 1LL; return (binary_left == binary_right); }())) {
		return scpp::string{"standard", 8};
	}
	if (([&]() -> scpp::bool_t { const auto binary_left = (var_args_0).size(); const auto binary_right = 2LL; return (binary_left == binary_right); }())) {
		return (var_args_0).at(1L);
	}
	return scpp::string{"", 0};
}
}
