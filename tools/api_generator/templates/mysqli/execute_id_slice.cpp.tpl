#pragma once
#include "scpp/mysqli/mysqli_stmt.hpp"
#include "scpp/vectors.hpp"
#include "scpp/string/type.hpp"
#include <array>
#include <concepts>

namespace scpp::mysqli_api {
struct scalar_bind {
    enum class kind { integer, real, text, null_value } type;
    union { int64 integer; float64 real; const string* text; };
    template<std::integral T> scalar_bind(T value) : type(kind::integer), integer(value) {}
    scalar_bind(float64 value) : type(kind::real), real(value) {}
    scalar_bind(const string& value) : type(kind::text), text(&value) {}
    scalar_bind(std::nullptr_t) : type(kind::null_value) {}
};
bool_t execute_id_slice_binds(const mysqli_stmt&, const vector_int64&, int64, int64,
                              const string&, const scalar_bind*, std::size_t);
template<class... Values>
bool_t execute_id_slice(const mysqli_stmt& stmt, const vector_int64& ids, int64 offset, int64 count,
                        const string& types, const Values&... values) {
    const std::array<scalar_bind, sizeof...(Values)> tail{scalar_bind(values)...};
    return execute_id_slice_binds(stmt, ids, offset, count, types, tail.data(), tail.size());
}
}
