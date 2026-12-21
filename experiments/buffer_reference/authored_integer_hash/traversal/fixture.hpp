#pragma once

#include <cstdint>

enum class holes { none, alternating, scattered, all };

struct fixture;
struct scan_input {
    const void* entries;
    const void* live;
    std::int64_t checksum;
    std::int64_t digest;
    std::int64_t live_count;
};
using scan_fn = std::int64_t (*)(const void*, const void*);

fixture* make_fixture(std::int64_t size, holes pattern, bool mismatched = false);
void drop_fixture(fixture*) noexcept;
scan_input scan_view(const fixture&) noexcept;

std::int64_t handwritten_scan(const void*, const void*);
std::int64_t handwritten_digest(const void*, const void*);
std::int64_t emitted_cpp_scan(const void*, const void*);
std::int64_t emitted_cpp_digest(const void*, const void*);
extern "C" std::int64_t fn_ordered_scan(const void*, const void*);
extern "C" std::int64_t fn_ordered_digest(const void*, const void*);
