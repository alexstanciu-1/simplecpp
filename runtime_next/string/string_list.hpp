#pragma once
#include <algorithm>
#include <scpp/string.hpp>
#include "storage.hpp"
#include "compact_buffer.hpp"

namespace scpp::sdk_detail {
// The prepared call supplies one live compact prefix. The view and its
// references expire before returning to the caller.
template<class Cell>
class list_view {
    const scpp_ir::buffer_header& storage;
public:
    explicit list_view(const void* input) : storage(*static_cast<const scpp_ir::buffer_header*>(input)) {}
    const Cell* data() const noexcept { return reinterpret_cast<const Cell*>(storage.data); }
    int64 size() const noexcept { return storage.live; }
    int64 iteration_limit() const noexcept { return size(); }
    bool iteration_next(int64& position, int64 stop, int64& key, Cell& value) const {
        if (position >= stop) return false;
        key = position;
        value = at(position++);
        return true;
    }
    bool iteration_next(int64& position, int64 stop, Cell& value) const {
        int64 key;
        return iteration_next(position, stop, key, value);
    }
    const Cell& at(int64 index) const {
        if (static_cast<uint64_t>(index) >= storage.live) scpp_ir::buffer_failure(1);
        return data()[index];
    }
};
using string_list = list_view<string>;

// Build an independent prefix so a failed scan never leaks a partial row.
template<class Cell>
class staged_rows {
    scpp_ir::buffer_owner<Cell> staged;
public:
    int64 size() const noexcept { return staged.live; }
    scpp_ir::buffer_header& storage() noexcept { return staged; }
    void reserve(uint64_t count) { scpp_ir::buffer_grow(staged.layout, staged, count); }
    void append(Cell value) { staged.append(std::move(value)); }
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
