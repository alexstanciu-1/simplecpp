#include <scpp/exception.hpp>
#include "string_list.hpp"

// Both source protocols share one enumeration. Only result<T> asks for an error.
// The caller owns an initialized empty payload. Publish success after handoff.
extern "C" void scpp_scan(void* present, void* output, void* failure, const void* input) {
    std::vector<std::string> names;
    auto& success = *static_cast<scpp::int64*>(present);
    if (const auto* message = scan_names(*static_cast<const scpp::string*>(input), names)) {
        if (failure) *static_cast<scpp::exception*>(failure) = scpp::exception{scpp::string{message}};
        success = 0;
        return;
    }
    scpp::sdk_detail::string_rows staged;
    staged.reserve(names.size());
    for (const auto& name : names) staged.append(owned_string(name));
    staged.finish(present, output, true);
}
