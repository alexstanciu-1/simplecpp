#include <scpp/string.hpp>
#include "storage.hpp"
#include "compact_buffer.hpp"
#include <exception>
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

#include "boxed/query_fields.hpp"

namespace scpp::php {
namespace {
// A list supplies implicit positions. A map supplies its dense insertion-order keys.
// Only the generated query overloads can supply these physical projections.
class compact_query : public query_fields {
    template<class T>
    static const T& read(const scpp_ir::buffer_header& storage, uint32_t i) {
        return *reinterpret_cast<const T*>(storage.data + i * sizeof(T));
    }

public:
    using query_fields::query_fields;

    void write(const scpp_ir::buffer_header* keys, int64 key_kind,
               const scpp_ir::buffer_header& values, int64 value_kind) {
        for (uint32_t i = 0; i < values.live; ++i) {
            path_.clear();
            if (!keys) key(static_cast<int64>(i), true);
            else if (key_kind == 1) key(read<string>(*keys, i), true);
            else key(read<int64>(*keys, i), true);
            switch (value_kind) {
            case 1: leaf(read<string>(values, i)); break;
            case 2: leaf(read<int64>(values, i)); break;
            case 3: leaf(read<uint8>(values, i)); break;
            case 4: leaf(read<double>(values, i)); break;
            default: std::terminate();
            }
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
    query.write(static_cast<const scpp_ir::buffer_header*>(keys), key_kind,
                *static_cast<const scpp_ir::buffer_header*>(values), value_kind);
    ::new (destination) string(query.finish());
}
}
