#pragma once
#include <cstddef>
#include <memory>
#include <new>
#include <utility>
#include <vector>

// Own the values produced by a straight-line LLVM body, including partially
// evaluated statements when a runtime call throws. Addresses survive growth.
struct llvm_string_frame {
    using value = std::unique_ptr<void, void(*)(void*)>;
    // Values kept across statement boundaries cannot move. Small slots are
    // reclaimed by the same ordered cleanup that owns overflow allocations.
    struct slot {
        alignas(std::max_align_t) std::byte storage[32];
        bool occupied = false;
    };
    slot slots[8];
    std::vector<value> values;

    llvm_string_frame() = default;
    llvm_string_frame(const llvm_string_frame&) = delete;
    llvm_string_frame& operator=(const llvm_string_frame&) = delete;

    // Construct an immovable scoped object directly in its final allocation.
    template<class Factory> void* construct(Factory make) {
        using T = decltype(make());
        value next(new T(make()), [](void* p) { delete static_cast<T*>(p); });
        return values.emplace_back(std::move(next)).get();
    }

    template<class T> void* own(T object) {
        if constexpr (sizeof(T) <= sizeof(slot::storage) && alignof(T) <= alignof(slot)) {
            for (auto& local : slots) {
                if (local.occupied) continue;
                auto* result = ::new (local.storage) T(std::move(object));
                local.occupied = true;
                value next(&local, [](void* address) {
                    auto& local = *static_cast<slot*>(address);
                    std::destroy_at(std::launder(reinterpret_cast<T*>(local.storage)));
                    local.occupied = false;
                });
                values.emplace_back(std::move(next));
                return result;
            }
        }
        value next(new T(std::move(object)), [](void* p) { delete static_cast<T*>(p); });
        return values.emplace_back(std::move(next)).get();
    }
    ~llvm_string_frame() { while (!values.empty()) values.pop_back(); }
};
