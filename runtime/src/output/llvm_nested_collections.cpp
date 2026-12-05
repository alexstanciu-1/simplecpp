#include "string_frame.hpp"
#include "llvm_value_vector_abi.hpp"
#include "llvm_value_hash_abi.hpp"
#include "llvm_shared_key.hpp"

// Only insertion needs to know the concrete child type. Each stored collection
// has one stable allocation; a transient input borrows until insertion copies it.
namespace {
struct child {
    const llvm_nested_type* type;
    void* value;
    bool owns;

    child(const llvm_nested_type* kind, void* input) : type(kind), value(input), owns(false) {}
    static child take(const llvm_nested_type* type, void* value) {
        child result(type, type->move(nullptr, value));
        result.owns = true;
        return result;
    }
    child(const child& source) : type(source.type), value(type->copy(source.value)), owns(true) {}
    child(child&& source) noexcept : type(source.type), value(source.value), owns(std::exchange(source.owns, false)) {}
    child& operator=(child&& source) noexcept {
        if (this != &source) {
            if (owns) type->destroy(value);
            type = source.type;
            value = source.value;
            owns = std::exchange(source.owns, false);
        }
        return *this;
    }
    child& operator=(const child& source) {
        if (this != &source) type->assign(value, source.value);
        return *this;
    }
    ~child() { if (owns) type->destroy(value); }
};
using sequence = std::vector<child>;
bool llvm_hash_value_present(const child&) { return true; }
using string_table = scpp::detail::hash_table<scpp::string, child, string_policy>;
using integer_table = scpp::detail::hash_table<int64_t, child, integer_policy>;
using unsigned_table = scpp::detail::hash_table<uint32_t, child, integer_policy>;
}

// Internal base operations take child slots. The public bridge below accepts
// native child addresses, including addresses borrowed by a writable traversal.
SCPP_LLVM_VALUE_VECTOR(nested_slots, child)

extern "C" void* scpp_llvm_nested_child_address(child* slot) {
    return slot ? slot->value : nullptr;
}
extern "C" void scpp_llvm_push_nested_slots_with_type(sequence* rows, void* value, const llvm_nested_type* type) {
    child input(type, value);
    scpp_llvm_push_nested_slots(rows, &input);
}
extern "C" void scpp_llvm_push_take_nested_slots_with_type(sequence* rows, void* value, const llvm_nested_type* type) {
    auto entry = child::take(type, value);
    scpp_llvm_push_take_nested_slots(rows, &entry);
}
extern "C" void scpp_llvm_set_take_nested_slots_with_type(sequence* rows, const int64_t* index, void* value, const llvm_nested_type* type) {
    auto& slot = (*rows)[scpp::detail::vector_index(*index, rows->size())];
    type->move(slot.value, value);
}
extern "C" void scpp_llvm_set_nested_slots_with_type(sequence* rows, const int64_t* index, void* value, const llvm_nested_type* type) {
    child input(type, value);
    scpp_llvm_set_nested_slots(rows, index, &input);
}
extern "C" void scpp_llvm_resize_nested_slots_with_type(llvm_string_frame* frame, sequence* rows, const int64_t* count, void* value, const llvm_nested_type* type) {
    child input(type, value);
    scpp_llvm_resize_nested_slots(frame, rows, count, &input);
}
extern "C" void* scpp_llvm_filled_nested_slots_with_type(llvm_string_frame* frame, const int64_t* count, void* value, const llvm_nested_type* type) {
    child input(type, value);
    return scpp_llvm_filled_nested_slots(frame, count, &input);
}

#define NESTED_HASH(Name, Table) \
SCPP_LLVM_VALUE_HASH(Name, Table) \
extern "C" void scpp_llvm_insert_literal_##Name##_with_type(Table* rows, const Table::key_type* key, void* value, const llvm_nested_type* type) { \
    child input(type, value); \
    scpp_llvm_insert_literal_##Name(rows, key, &input); \
} \
extern "C" void scpp_llvm_insert_literal_take_##Name##_with_type(Table* rows, const Table::key_type* key, void* value, const llvm_nested_type* type) { \
    if (rows->find(*key)) throw std::invalid_argument("duplicate_initializer_key"); \
    rows->set(*key, child::take(type, value)); \
} \
extern "C" void scpp_llvm_set_take_##Name##_with_type(Table* rows, const Table::key_type* key, void* value, const llvm_nested_type* type) { \
    const auto position = rows->locate(*key).position; \
    if (position == UINT32_MAX) rows->set(*key, child::take(type, value)); \
    else type->move(rows->at_slot(position).value.value, value); \
} \
extern "C" void scpp_llvm_set_##Name##_with_type(Table* rows, const Table::key_type* key, void* value, const llvm_nested_type* type) { \
    child input(type, value); \
    const auto position = rows->locate(*key).position; \
    if (position == UINT32_MAX) rows->set(*key, input); \
    else rows->at_slot(position).value = input; \
}

NESTED_HASH(nested_hash_string, string_table)
NESTED_HASH(nested_hash_int64, integer_table)
NESTED_HASH(nested_hash_uint32, unsigned_table)
NESTED_HASH(nested_hash_shared_key, shared_key_table<child>)
SCPP_LLVM_APPEND_INT_HASH(nested_hash_int64, integer_table)
extern "C" void scpp_llvm_push_take_nested_hash_int64_with_type(integer_table* rows, void* value, const llvm_nested_type* type) {
    const auto key = llvm_next_hash_key(rows);
    rows->set(key, child::take(type, value));
}
extern "C" void scpp_llvm_push_nested_hash_int64_with_type(integer_table* rows, void* value, const llvm_nested_type* type) {
    child input(type, value);
    scpp_llvm_push_nested_hash_int64(rows, &input);
}
