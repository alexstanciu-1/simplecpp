#pragma once
#include <algorithm>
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
    int64 iteration_limit() const noexcept { return size(); }
    bool iteration_next(int64& position, int64 stop, int64& key, string& value) const {
        if (position >= stop) return false;
        key = position;
        value = at(position++);
        return true;
    }
    const string& at(int64 index) const {
        if (static_cast<uint64_t>(index) >= storage.live) scpp_ir::buffer_failure(1);
        return *reinterpret_cast<const string*>(storage.data + index * sizeof(string));
    }
};

// Build an independent prefix so a failed scan never leaks a partial row.
template<class Cell>
class staged_rows {
    scpp_ir::buffer_owner<Cell> staged;
public:
    int64 size() const noexcept { return staged.live; }
    scpp_ir::buffer_header& storage() noexcept { return staged; }
    void reserve(uint64_t count) { scpp_ir::buffer_grow(staged.layout, staged, count); }
    void append(Cell value) {
        if (staged.live == staged.limit) {
            if (staged.live == UINT32_MAX) scpp_ir::buffer_failure(3);
            reserve(std::min<uint64_t>(UINT32_MAX, uint64_t(staged.live) * 2 + 1));
        }
        scpp_ir::buffer_append(staged.layout, staged, &value, &staged.layout);
    }
    void replace(void* output) {
        scpp_ir::buffer_replace(staged.layout, *static_cast<scpp_ir::buffer_header*>(output), staged);
    }
    void finish(void* present, void* output, bool success) {
        if (success) replace(output);
        *static_cast<int64*>(present) = success;
    }
};
using string_rows = staged_rows<string>;
}
