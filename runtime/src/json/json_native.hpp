#pragma once
#include "mixed_value.hpp"
#include "dynamic_value.hpp"
#include "json_writer.hpp"
namespace scpp::detail::json {
outcome<dynamic_value> decode(std::string_view input);
outcome<mixed_value> decode_mixed(std::string_view input);
outcome<std::string> encode(const mixed_value& value);
outcome<std::string> encode_publication(const mixed_value& value);
outcome<std::string> encode(const dynamic_value& value);
}
