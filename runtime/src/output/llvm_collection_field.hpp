#pragma once
#include <any>
#include <utility>

// Use the same concrete collection and copy operations as local LLVM values.
// Assign in place because a receiver may already have borrowed this field slot.
struct llvm_collection_field {
    std::any storage;
    void* (*address)(std::any&);
    void (*assign)(std::any&, const std::any&);

    template<class T> explicit llvm_collection_field(std::in_place_type_t<T>)
        : storage(std::in_place_type<T>),
          address([](std::any& value) -> void* { return std::any_cast<T>(&value); }),
          assign([](std::any& target, const std::any& value) {
              std::any_cast<T&>(target) = std::any_cast<const T&>(value);
          }) {}
    llvm_collection_field(const llvm_collection_field&) = default;
    llvm_collection_field(llvm_collection_field&&) noexcept = default;
    llvm_collection_field& operator=(const llvm_collection_field& source) {
        assign(storage, source.storage);
        return *this;
    }
};

void llvm_record_add_collection(void* owner, llvm_collection_field value);
