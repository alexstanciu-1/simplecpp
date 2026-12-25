// Link directly to the installed physical provider. No compiler or runtime headers.
#include <cstddef>
#include <cstdint>
#include <cstdio>
#include <cstdlib>
#include <cstring>
#include <new>
#include <csignal>
#include <sys/resource.h>
#include <sys/wait.h>
#include <unistd.h>

namespace scpp_ir::exact { struct header; }
using Control = scpp_ir::exact::header;
using Init = void (*)(void*, const void*);
using Drop = void (*)(void*) noexcept;
using std::size_t;
extern "C" {
Control* scpp_owner_exact_value(const void*, size_t, size_t);
Control* scpp_owner_exact_construct_record(const void*, size_t, size_t, Init);
void* scpp_owner_exact_require(Control**, size_t);
Control* scpp_owner_exact_retain_shared(Control*) noexcept;
Control* scpp_owner_exact_retain_weak(Control*) noexcept;
Control* scpp_owner_exact_lock(Control*) noexcept;
Control* scpp_owner_exact_take(Control**) noexcept;
void scpp_owner_exact_drop_shared(Control**, size_t, Drop) noexcept;
void scpp_owner_exact_drop_weak(Control**) noexcept;
void scpp_owner_exact_replace_shared(Control**, Control*, size_t, Drop) noexcept;
void scpp_owner_exact_replace_weak(Control**, Control*) noexcept;
void* scpp_owner_direct_value(const void*, size_t, size_t);
void* scpp_owner_direct_construct_record(const void*, size_t, size_t, Init);
void* scpp_owner_direct_require(void**);
void* scpp_owner_direct_take(void**) noexcept;
void scpp_owner_exact_drop_unique(void**, size_t, Drop) noexcept;
void scpp_owner_direct_replace_unique(void**, void*, size_t, Drop) noexcept;
}

#define CHECK(test) do { if (!(test)) { std::fprintf(stderr, "%d: %s\n", __LINE__, #test); std::abort(); } } while (false)

namespace {
constexpr size_t prefix = 8;
Control* shared;
Control* observer;
int shared_drops;

void on_shared_drop(void* payload) noexcept {
    ++shared_drops;
    // The replacement is visible, the old owner has expired, and destruction
    // can release the last explicit weak hold before the implicit one.
    CHECK(*static_cast<int*>(payload) == 41);
    CHECK(*static_cast<int*>(scpp_owner_exact_require(&shared, prefix)) == 42);
    CHECK(!scpp_owner_exact_lock(observer));
    scpp_owner_exact_replace_weak(&observer, nullptr);
}

void reentrant_release() {
    int first = 41, next = 42;
    shared = scpp_owner_exact_value(&first, sizeof first, prefix);
    observer = scpp_owner_exact_retain_weak(shared);
    auto* locked = scpp_owner_exact_lock(observer);
    CHECK(locked == shared);
    auto* moved = scpp_owner_exact_take(&locked);
    CHECK(!locked && moved == shared);
    scpp_owner_exact_replace_shared(&shared, scpp_owner_exact_retain_shared(shared), prefix, on_shared_drop);
    scpp_owner_exact_replace_weak(&observer, scpp_owner_exact_retain_weak(observer));
    scpp_owner_exact_drop_shared(&moved, prefix, on_shared_drop);
    CHECK(!shared_drops);
    scpp_owner_exact_replace_shared(&shared, scpp_owner_exact_value(&next, sizeof next, prefix), prefix, on_shared_drop);
    CHECK(shared_drops == 1 && !observer);
    observer = scpp_owner_exact_retain_weak(shared);
    scpp_owner_exact_replace_shared(&shared, nullptr, prefix, nullptr);
    CHECK(!shared && !scpp_owner_exact_lock(observer));
    auto* expired = scpp_owner_exact_retain_weak(observer);
    scpp_owner_exact_replace_weak(&observer, nullptr);
    CHECK(expired && !scpp_owner_exact_lock(expired));
    scpp_owner_exact_drop_weak(&expired);
}

int live_fields, completed_drops;
struct Field {
    Field() { ++live_fields; }
    ~Field() { --live_fields; }
};
struct Failure {};
struct alignas(16) Record {
    Field member;
    explicit Record(bool fail) { if (fail) throw Failure{}; }
    ~Record() { ++completed_drops; }
};
void construct(void* out, const void* input) {
    CHECK(reinterpret_cast<std::uintptr_t>(out) % alignof(Record) == 0);
    ::new (out) Record(*static_cast<const bool*>(input));
}
void destroy(void* record) noexcept {
    static_cast<Record*>(record)->~Record();
}

void construction() {
    constexpr size_t alignment = alignof(Record);
    bool fail = false;
    auto* owner = scpp_owner_exact_construct_record(&fail, sizeof(Record), alignment, construct);
    auto* unique = scpp_owner_direct_construct_record(&fail, sizeof(Record), alignment, construct);
    auto* old = scpp_owner_exact_require(&owner, alignment);
    auto* direct = scpp_owner_direct_require(&unique);
    CHECK(live_fields == 2 && !completed_drops);
    fail = true;
    try {
        auto* next = scpp_owner_exact_construct_record(&fail, sizeof(Record), alignment, construct);
        scpp_owner_exact_replace_shared(&owner, next, alignment, destroy);
        CHECK(false);
    } catch (Failure&) {}
    try {
        auto* next = scpp_owner_direct_construct_record(&fail, sizeof(Record), alignment, construct);
        scpp_owner_direct_replace_unique(&unique, next, alignment, destroy);
        CHECK(false);
    } catch (Failure&) {}
    CHECK(live_fields == 2 && !completed_drops);
    CHECK(scpp_owner_exact_require(&owner, alignment) == old);
    CHECK(scpp_owner_direct_require(&unique) == direct);
    scpp_owner_exact_drop_shared(&owner, alignment, destroy);
    scpp_owner_exact_drop_unique(&unique, alignment, destroy);
    CHECK(!unique && !live_fields && completed_drops == 2);
}

void* destination;
int unique_drops;
void on_unique_drop(void* payload) noexcept {
    auto value = *static_cast<int*>(payload);
    ++unique_drops;
    if (value == 1) CHECK(destination && *static_cast<int*>(destination) == 2);
    else CHECK(value == 2 && !destination);
}

void unique_transfer() {
    constexpr size_t alignment = 64;
    int first = 1, next = 2;
    destination = scpp_owner_direct_value(&first, sizeof first, alignment);
    auto* source = scpp_owner_direct_value(&next, sizeof next, alignment);
    CHECK(reinterpret_cast<std::uintptr_t>(source) % alignment == 0);
    auto* original = source;
    scpp_owner_direct_replace_unique(&destination, scpp_owner_direct_take(&source), alignment, on_unique_drop);
    CHECK(!source && destination == original && unique_drops == 1);
    scpp_owner_exact_drop_unique(&source, alignment, on_unique_drop);
    scpp_owner_exact_drop_unique(&destination, alignment, on_unique_drop);
    CHECK(!destination && unique_drops == 2);
}

void overflow(Control* (*retain)(Control*) noexcept, size_t offset) {
    auto child = fork();
    CHECK(child >= 0);
    if (!child) {
        rlimit limit{};
        setrlimit(RLIMIT_CORE, &limit);
        std::signal(SIGILL, SIG_DFL);
        int value = 0;
        auto* owner = scpp_owner_exact_value(&value, sizeof value, prefix);
        // Seed the qualified two-u32 prefix only in this disposable child.
        const std::uint32_t max = UINT32_MAX;
        std::memcpy(reinterpret_cast<unsigned char*>(owner) + offset, &max, sizeof max);
        retain(owner);
        _exit(1);
    }
    int status;
    CHECK(waitpid(child, &status, 0) == child);
    CHECK(WIFSIGNALED(status) && WTERMSIG(status) == SIGILL);
}
}

int main() {
    CHECK(!scpp_owner_exact_lock(nullptr));
    CHECK(!scpp_owner_exact_retain_shared(nullptr));
    CHECK(!scpp_owner_exact_retain_weak(nullptr));
    reentrant_release();
    construction();
    unique_transfer();
    overflow(scpp_owner_exact_retain_shared, 0);
    overflow(scpp_owner_exact_lock, 0);
    overflow(scpp_owner_exact_retain_weak, 4);
    std::puts("Ownership ABI OK");
}
