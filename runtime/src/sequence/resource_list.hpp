#pragma once
#include <utility>

namespace scpp::detail {
// Native modules own their embedded rows. The SDK keeps them private and
// projects them into the caller's compact list only when a field is read.
template<class List, class Value>
void append_resource_row(List& rows, Value value) {
    if constexpr (requires { rows.append(std::move(value)); }) rows.append(std::move(value));
    else rows.push_back(std::move(value));
}
}
