#pragma once
#include <scpp/string.hpp>
#include "storage.hpp"
#include "compact_buffer.hpp"

namespace scpp::sdk_detail {
// The prepared call supplies one live compact string prefix. The view and its
// references expire before returning to the caller.
class string_list {
    const scpp_ir::buffer_header& storage;
public:
    explicit string_list(const void* input) : storage(*static_cast<const scpp_ir::buffer_header*>(input)) {}
    int64 size() const noexcept { return storage.live; }
    const string& at(int64 index) const {
        if (static_cast<uint64_t>(index) >= storage.live) scpp_ir::buffer_failure(1);
        return *reinterpret_cast<const string*>(storage.data + index * sizeof(string));
    }
};
}
