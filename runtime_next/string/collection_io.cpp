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

#include "boxed/query_fields.hpp"

namespace scpp::php {
namespace {
// Only the approved floating list retains PHP precision and warning handling here.
class compact_query : public query_fields {
public:
    using query_fields::query_fields;

    void write(const scpp_ir::buffer_header& values) {
        for (uint32_t i = 0; i < values.live; ++i) {
            path_.clear();
            key(static_cast<int64>(i), true);
            leaf(*reinterpret_cast<const double*>(values.data + i * sizeof(double)));
        }
    }
};
}

extern "C" void scpp_query(void* destination, const void* keys, int64 key_kind, const void* values,
                           int64 value_kind, const void* prefix, const void* separator, int64 mode) {
    const string empty;
    const nullable_string absent;
    compact_query query(prefix ? *static_cast<const string*>(prefix) : empty,
                        separator ? *static_cast<const nullable_string*>(separator) : absent, mode);
    if (keys || key_kind != 0 || value_kind != 4) std::terminate();
    query.write(*static_cast<const scpp_ir::buffer_header*>(values));
    ::new (destination) string(query.finish());
}
}
