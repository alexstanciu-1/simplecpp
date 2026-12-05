#pragma once
#include <any>
#include <utility>
#include <vector>

template<class T> void llvm_assign_collection_field(T& target, const T& source) {
    target = source;
}

// Application vectors replace their storage on copy, including its observable capacity.
template<class T> void llvm_assign_collection_field(std::vector<T>& target, const std::vector<T>& source) {
    if (&target != &source) std::vector<T>(source).swap(target);
}

// A recursive container owns each child through its concrete collection operations.
// Assignment keeps the child's address stable for a selected writable reference.
struct llvm_nested_type {
    void* (*copy)(const void*);
    void (*assign)(void*, const void*);
    void (*destroy)(void*);
    void* (*move)(void*, void*);
};

template<class T> constexpr llvm_nested_type llvm_nested_operations() {
    return {
        [](const void* input) -> void* { return new T(*static_cast<const T*>(input)); },
        [](void* target, const void* input) { llvm_assign_collection_field(*static_cast<T*>(target), *static_cast<const T*>(input)); },
        [](void* value) { delete static_cast<T*>(value); },
        [](void* target, void* value) -> void* {
            auto& source = *static_cast<T*>(value);
            if (!target) return new T(std::move(source));
            *static_cast<T*>(target) = std::move(source);
            return target;
        }
    };
}

#define SCPP_LLVM_NESTED_TYPE(Name, Type) \
extern "C" const llvm_nested_type scpp_llvm_nested_type_##Name = llvm_nested_operations<Type>();

// Use the same concrete collection and copy operations as local LLVM values.
// Assign in place because a receiver may already have borrowed this field slot.
struct llvm_collection_field {
    std::any storage;
    void* (*address)(std::any&);
    llvm_collection_field (*move_value)(std::any&);
    void (*assign)(std::any&, const std::any&);
    void (*move_assign)(std::any&, std::any&);

    template<class T, class... Args> explicit llvm_collection_field(std::in_place_type_t<T>, Args&&... args)
        : storage(std::in_place_type<T>, std::forward<Args>(args)...),
          address([](std::any& value) -> void* { return std::any_cast<T>(&value); }),
          move_value([](std::any& value) {
              return llvm_collection_field(std::in_place_type<T>, std::move(std::any_cast<T&>(value)));
          }),
          assign([](std::any& target, const std::any& value) {
              llvm_assign_collection_field(std::any_cast<T&>(target), std::any_cast<const T&>(value));
          }),
          move_assign([](std::any& target, std::any& value) {
              std::any_cast<T&>(target) = std::move(std::any_cast<T&>(value));
          }) {}
    llvm_collection_field(const llvm_collection_field&) = default;
    llvm_collection_field(llvm_collection_field&&) noexcept = default;
    llvm_collection_field& operator=(const llvm_collection_field& source) {
        assign(storage, source.storage);
        return *this;
    }
};

void llvm_record_add_collection(void* owner, llvm_collection_field value);
