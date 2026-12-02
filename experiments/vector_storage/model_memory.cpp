#include <scpp/vectors.hpp>
#include <array>
#include <cstddef>
#include <cstdio>
#include <cstdlib>
#include <malloc.h>
#include <memory>
#include <new>
#include <vector>

// Count logical allocation calls. mallinfo2 below also accounts for allocator
// rounding and mmap-backed allocations on the dev002 glibc target.
static std::size_t allocations;
void* operator new(std::size_t size) {
    ++allocations;
    if (void* p = std::malloc(size ? size : 1)) return p;
    throw std::bad_alloc();
}
void* operator new[](std::size_t size) { return ::operator new(size); }
void operator delete[](void* p) noexcept { std::free(p); }
void operator delete[](void* p, std::size_t) noexcept { std::free(p); }
void operator delete(void* p) noexcept { std::free(p); }
void operator delete(void* p, std::size_t) noexcept { std::free(p); }

#if defined(STD_VECTOR_CONTROL)
using field = std::vector<scpp::string>;
static void add(field& v, const scpp::string& value) { v.push_back(value); }
#else
using field = scpp::vector_string;
static void add(field& v, const scpp::string& value) { v.append(value); }
#endif

struct model { std::array<field, 4> names; };
static std::size_t heap_bytes() {
    const auto stats = mallinfo2();
    return stats.uordblks + stats.hblkhd;
}
int main(int argc, char** argv) {
    if (argc != 2) return 1;
    const auto every = std::strtoul(argv[1], nullptr, 10);
    constexpr std::size_t count = 8192;
    const scpp::string value("Each vector stores an independently owned copy of this long string.");
    const auto before = heap_bytes();
    const auto calls = allocations;
    auto models = std::make_unique<model[]>(count);
    std::size_t length = 0;
    for (std::size_t i = 0; i < count; ++i) {
        for (auto& f : models[i].names) {
            if (every && i % every == 0) {
                for (int j = 0; j < 4; ++j) add(f, value);
            }
            length += f.size();
        }
    }
    const auto live = heap_bytes() - before;
    std::printf("every=%lu model_bytes=%zu live_heap=%zu allocations=%zu items=%zu\n",
                every, sizeof(model), live, allocations - calls, length);
    return length == (every ? ((count + every - 1) / every) * 16 : 0) ? 0 : 1;
}
