#pragma once
#include "string_frame.hpp"
#include <scpp/mysqli/bind_param.hpp>
#include <vector>

// The driver copies these descriptors. Their addresses name the source slots
// whose lifetime and confinement preparation checked at the bind site.
extern "C" void* scpp_llvm_db_bind(llvm_string_frame* frame, const scpp::mysqli_stmt* statement,
                                  const scpp::string* format, const char* tags, void** values, int64_t count) {
    std::vector<scpp::detail::db_slot> slots;
    slots.reserve(count);
    for (int64_t i = 0; i < count; ++i) {
        switch (tags[i]) {
        case 'i': slots.emplace_back(*static_cast<scpp::int64*>(values[i])); break;
        case 'd': slots.emplace_back(*static_cast<scpp::float64*>(values[i])); break;
        case 's': slots.emplace_back(*static_cast<scpp::string*>(values[i])); break;
        case 'm': slots.emplace_back(*static_cast<scpp::mixed*>(values[i])); break;
        }
    }
    return frame->own(scpp::mysqli_api::bind_slots(*statement, *format, slots.data(), slots.size()));
}
