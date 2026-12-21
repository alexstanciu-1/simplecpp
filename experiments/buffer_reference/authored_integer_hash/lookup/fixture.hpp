#pragma once

#include <cstdint>

struct lookup_fixture;
struct lookup_input {
    const void* table;
    const void* buckets;
    const void* entries;
    const void* queries;
    std::int64_t checksum;
};
using lookup_fn = std::int64_t (*)(const void*, const void*, const void*, const void*);

lookup_fixture* make_lookup_fixture(std::int64_t size, bool misses, bool use_ordered_swiss);
void drop_lookup_fixture(lookup_fixture*) noexcept;
lookup_input lookup_view(const lookup_fixture&) noexcept;
void check_ordered_lookup();

std::int64_t handwritten_lookup(const void*, const void*, const void*, const void*);
std::int64_t ordered_swiss_lookup(const void*, const void*, const void*, const void*);
std::int64_t emitted_cpp_lookup(const void*, const void*, const void*, const void*);
extern "C" std::int64_t fn_ordered_lookup(const void*, const void*, const void*, const void*);
