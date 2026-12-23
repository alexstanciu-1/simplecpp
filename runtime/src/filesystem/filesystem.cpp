#include "filesystem_provider.hpp"

#include "values.inc"

namespace scpp::fs {
result_vector_string scan(const string& path) {
    std::vector<std::string> names;
    if (const auto* error = scan_names(path, names)) return result_vector_string{failure(error)};
    vector_string values;
    for (const auto& item : names) values.append(owned_string(item));
    return result_vector_string{std::move(values)};
}
}
