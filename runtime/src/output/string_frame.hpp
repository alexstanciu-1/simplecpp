#pragma once
#include <memory>
#include <utility>
#include <vector>

// Own the values produced by a straight-line LLVM body, including partially
// evaluated statements when a runtime call throws. Addresses survive growth.
struct llvm_string_frame {
    using value = std::unique_ptr<void, void(*)(void*)>;
    std::vector<value> values;

    template<class T> void* own(T object) {
        value next(new T(std::move(object)), [](void* p) { delete static_cast<T*>(p); });
        return values.emplace_back(std::move(next)).get();
    }
    ~llvm_string_frame() { while (!values.empty()) values.pop_back(); }
};
