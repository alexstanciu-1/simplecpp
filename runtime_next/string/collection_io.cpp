#include <scpp/string.hpp>
#include "storage.hpp"
#include "compact_buffer.hpp"
#include <type_traits>

// The C++ consumer takes the completed string out of its fresh return slot.
static_assert(std::is_nothrow_move_constructible_v<scpp::string>);

namespace scpp_boot {
extern int argument_count;
extern char** argument_values;
}

// The destination is the projected compact field, never the enclosing record.
// Keep its old state until all strings are live in the independent owner.
extern "C" void scpp_cli_arguments(void* destination) {
    using namespace scpp_ir;
    buffer_owner<scpp::string> staged;
    buffer_grow(staged.layout, staged, scpp_boot::argument_count);
    for (int i = 0; i < scpp_boot::argument_count; ++i) {
        const auto* arg = scpp_boot::argument_values[i];
        ::new (staged.data + staged.live * staged.layout.width) scpp::string(arg, std::strlen(arg));
        ++staged.live;
    }
    buffer_replace(staged.layout, *static_cast<buffer_header*>(destination), staged);
}

// Borrow the live prefix for this call only. Publish the fresh result last.
extern "C" void scpp_join_strings(void* destination, const void* input, const void* delimiter) {
    const auto& items = *static_cast<const scpp_ir::buffer_header*>(input);
    const auto& separator = *static_cast<const scpp::string*>(delimiter);
    scpp::string result;
    for (uint32_t i = 0; i < items.live; ++i) {
        if (i) result.append(separator);
        result.append(*reinterpret_cast<const scpp::string*>(items.data + i * sizeof(scpp::string)));
    }
    ::new (destination) scpp::string(static_cast<scpp::string&&>(result));
}
