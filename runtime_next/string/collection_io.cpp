#include <scpp/string.hpp>
#include "storage.hpp"
#include "compact_buffer.hpp"
#include <exception>
#include <type_traits>

// The C++ consumer takes the completed string out of its fresh return slot.
static_assert(std::is_nothrow_move_constructible_v<scpp::string>);

#include "cli_context.hpp"

// The destination is the projected compact field, never the enclosing record.
// Keep its old state until all strings are live in the independent owner.
extern "C" void scpp_cli_arguments(void* destination) {
    using namespace scpp_ir;
    buffer_owner<scpp::string> staged;
    buffer_grow(staged.layout, staged, scpp::detail::invocation.count);
    for (int i = 0; i < scpp::detail::invocation.count; ++i) {
        const auto* arg = scpp::detail::invocation.values[i];
        ::new (staged.data + staged.live * staged.layout.width) scpp::string(arg, std::strlen(arg));
        ++staged.live;
    }
    buffer_replace(staged.layout, *static_cast<buffer_header*>(destination), staged);
}
