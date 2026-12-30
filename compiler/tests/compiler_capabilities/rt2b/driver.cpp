// Link the unchanged emitted main unit with a marker in place of marker.phs.
// Use a separate executable for operator-new accounting so timing has no counter.
#include <chrono>
#include <cstdint>
#include <cstdio>
#include <cstdlib>
#include <malloc.h>
#include <new>

#ifdef COUNT_ALLOCATIONS
struct Sample {
    struct Entry { void* pointer; size_t requested, usable; } events[32];
    size_t calls, sum, live, used, peak, peak_used, retained, retained_used;
    bool marked;
};
static Sample* current;

static void* acquire(size_t bytes, size_t alignment) {
    void* memory = nullptr;
    if (posix_memalign(&memory, alignment, bytes ? bytes : 1)) throw std::bad_alloc();
    if (current) {
        auto& sample = *current;
        if (sample.calls == 32) std::abort();
        auto usable = malloc_usable_size(memory);
        sample.events[sample.calls++] = {memory, bytes, usable};
        sample.sum += bytes;
        sample.live += bytes;
        sample.used += usable;
        if (sample.live > sample.peak) sample.peak = sample.live;
        if (sample.used > sample.peak_used) sample.peak_used = sample.used;
    }
    return memory;
}

static void release(void* p) noexcept {
    if (current && p) {
        for (auto& entry : current->events) {
            if (entry.pointer != p) continue;
            current->live -= entry.requested;
            current->used -= entry.usable;
            entry.pointer = nullptr;
            break;
        }
    }
    std::free(p);
}

void* operator new(size_t n) { return acquire(n, __STDCPP_DEFAULT_NEW_ALIGNMENT__); }
void* operator new[](size_t n) { return ::operator new(n); }
void* operator new(size_t n, std::align_val_t a) { return acquire(n, size_t(a)); }
void* operator new[](size_t n, std::align_val_t a) { return ::operator new(n, a); }
void operator delete(void* p) noexcept { release(p); }
void operator delete[](void* p) noexcept { release(p); }
void operator delete(void* p, size_t) noexcept { release(p); }
void operator delete[](void* p, size_t) noexcept { release(p); }
void operator delete(void* p, std::align_val_t) noexcept { release(p); }
void operator delete[](void* p, std::align_val_t) noexcept { release(p); }
void operator delete(void* p, size_t, std::align_val_t) noexcept { release(p); }
void operator delete[](void* p, size_t, std::align_val_t) noexcept { release(p); }
#endif

#ifdef SCPP_TEST_CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
int64_t fn_tiny_local(int64_t);
int64_t fn_class_local(int64_t);
int64_t fn_copied_local(int64_t);
int64_t fn_lock_local(int64_t);
int64_t fn_managed_local(int64_t);
int64_t fn_cast_local(int64_t);
int64_t fn_weak_tail(int64_t);

int64_t fn_sample_retained(int64_t n) {
#ifdef COUNT_ALLOCATIONS
    if (current) {
        current->marked = true;
        current->retained = current->live;
        current->retained_used = current->used;
    }
#endif
    return n;
}
}
#ifdef SCPP_TEST_CPP
using namespace scpp_scalar;
#endif

struct Case { const char* name; int64_t (*call)(int64_t); };
static constexpr Case cases[] = {
    {"tiny", fn_tiny_local}, {"class", fn_class_local}, {"copy", fn_copied_local},
    {"lock", fn_lock_local}, {"managed", fn_managed_local}, {"cast", fn_cast_local},
    {"expired", fn_weak_tail},
};

extern "C" int __wrap_main(int argc, char** argv) {
    if (argc != 2) return 1;
    int64_t n = std::atoll(argv[1]);
    if (n <= 0 || n > 1000000000) return 2;
    for (auto [name, call] : cases) {
        if (call(7) != 7) return 3;
#ifdef COUNT_ALLOCATIONS
        Sample s{};
        current = &s;
        auto result = call(42);
        current = nullptr;
        if (result != 42 || s.live || s.used || (call == fn_weak_tail && !s.marked)) return 4;
        std::printf("%s,%zu,%zu,%zu,%zu,%zu,%zu", name, s.calls, s.sum, s.peak,
                    s.peak_used, s.retained, s.retained_used);
        for (size_t i = 0; i < s.calls; ++i) std::printf(",%zu", s.events[i].requested);
        std::puts("");
#else
        int64_t check = 0;
        auto start = std::chrono::steady_clock::now();
        for (int64_t i = 0; i < n; ++i) check += call(i);
        auto elapsed = std::chrono::steady_clock::now() - start;
        if (check != n * (n - 1) / 2) return 5;
        std::printf("%s,%.4f\n", name, std::chrono::duration<double, std::nano>(elapsed).count() / n);
#endif
    }
    return 0;
}
