#include "filesystem/scan.inc"
#include <scpp/exception.hpp>
#include "storage.hpp"
#include "compact_buffer.hpp"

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
    scpp_ir::buffer_owner<scpp::string> staged;
    scpp_ir::buffer_grow(staged.layout, staged, names.size());
    for (const auto& name : names) {
        ::new (staged.data + staged.live * staged.layout.width) scpp::string(owned_string(name));
        ++staged.live;
    }
    scpp_ir::buffer_replace(staged.layout, *static_cast<scpp_ir::buffer_header*>(output), staged);
    success = 1;
}
