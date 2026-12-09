#ifndef SCPP_SELECTOR_ROWS_V1
#define SCPP_SELECTOR_ROWS_V1
#include <array>
#include <cstdint>
#include <cstddef>
#include <optional>
#include <type_traits>
#include <stdexcept>
#include <string_view>
#include <variant>
#include <vector>

#if __has_include(<scpp/json/decode_record.hpp>)
#include <scpp/json/decode_record.hpp>
#include <expected>
#include <utility>
#endif

namespace App::selected {
namespace detail {
#if __has_include(<scpp/json/decode_record.hpp>)
inline std::nullptr_t read_null(::scpp::json::projection_decoder& d) {
    if (!d.take_null()) d.reject("expected null");
    return nullptr;
}
#endif

template<class V,class Read> decltype(auto) read_slot(const V& values, ::scpp::int64 i, Read fallback) {
    if constexpr (requires { values.scpp_escape_read_slot(i); }) return values.scpp_escape_read_slot(i);
    else return fallback();
}
}
}
#endif
