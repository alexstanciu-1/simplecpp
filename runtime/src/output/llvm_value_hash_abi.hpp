#pragma once
#include "../hash/hash_storage.hpp"
#include <scpp/string/type.hpp>

namespace {
struct string_policy {
    static uint64_t hash_key(const scpp::string& key) noexcept {
        return scpp::detail::hash_string_bytes(key.data(), key.size());
    }
    static bool equal_key(const scpp::string& left, const scpp::string& right) noexcept {
        return scpp::detail::hash_string_equal(left, right);
    }
};
struct integer_policy {
    static uint64_t hash_key(int64_t key) noexcept { return scpp::detail::hash_integer(key); }
    static bool equal_key(int64_t left, int64_t right) noexcept { return left == right; }
};
}


// Each prepared shape exports distinct C symbols while sharing the native table operations.
#define SCPP_LLVM_VALUE_HASH(Name, Table) \
SCPP_LLVM_NESTED_TYPE(Name, Table) \
extern "C" void scpp_llvm_reserve_##Name(Table* table, const int64_t* count) { \
    if (*count < 0 || static_cast<uint64_t>(*count) > UINT32_MAX / 2) throw std::length_error("hash_reserve_size_limit"); \
    if (*count) table->reserve_entries(static_cast<size_t>(*count)); \
} \
extern "C" void scpp_llvm_clear_##Name(Table* value) { *value = Table{}; } \
extern "C" void* scpp_llvm_empty_##Name(llvm_string_frame* frame) { \
    return frame->own(Table{}); \
} \
extern "C" void* scpp_llvm_copy_##Name(llvm_string_frame* frame, const Table* value) { \
    return frame->own(*value); \
} \
extern "C" void* scpp_llvm_take_##Name(llvm_string_frame* frame, Table* value) { \
    return frame->own(std::move(*value)); \
} \
extern "C" void scpp_llvm_store_##Name(Table* target, const Table* value) { \
    *target = *value; \
} \
extern "C" void scpp_llvm_record_add_##Name(void* owner) { \
    llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<Table>)); \
} \
extern "C" void scpp_llvm_assign_move_##Name(Table* target, Table* source) { \
    *target = std::move(*source); \
} \
extern "C" void* scpp_llvm_call_result_take_##Name(llvm_string_frame* frame, Table* (*body)(llvm_string_frame*, void*), void* args) { \
    llvm_string_frame local; \
    return frame->own(std::move(*body(&local, args))); \
} \
extern "C" void* scpp_llvm_call_result_##Name(llvm_string_frame* frame, Table* (*body)(llvm_string_frame*, void*), void* args) { \
    llvm_string_frame local; \
    return frame->own(*body(&local, args)); \
} \
extern "C" void scpp_llvm_insert_literal_##Name(Table* table, const Table::key_type* key, const Table::value_type* value) { \
    if (table->find(*key)) throw std::invalid_argument("duplicate_initializer_key"); \
    table->set(*key, *value); \
} \
extern "C" void scpp_llvm_insert_literal_take_##Name(Table* table, const Table::key_type* key, Table::value_type* value) { \
    if (table->find(*key)) throw std::invalid_argument("duplicate_initializer_key"); \
    table->set(*key, std::move(*value)); \
} \
extern "C" void scpp_llvm_set_take_##Name(Table* table, const Table::key_type* key, Table::value_type* value) { \
    table->set(*key, std::move(*value)); \
} \
extern "C" void scpp_llvm_set_##Name(Table* table, const Table::key_type* key, const Table::value_type* value) { \
    table->set(*key, *value); \
} \
extern "C" void* scpp_llvm_lookup_##Name(llvm_string_frame* frame, const Table* table, const Table::key_type* key) { \
    auto* value = table->find(*key); \
    return value ? frame->own(*value) : nullptr; \
} \
extern "C" void* scpp_llvm_get_##Name(llvm_string_frame* frame, const Table* table, const Table::key_type* key) { \
    if (auto* found = scpp_llvm_lookup_##Name(frame, table, key)) return found; \
    throw std::out_of_range("hash_missing_key"); \
} \
extern "C" void* scpp_llvm_has_##Name(llvm_string_frame* frame, const Table* table, const Table::key_type* key) { \
    return frame->own(table->find(*key) != nullptr); \
} \
extern "C" void* scpp_llvm_remove_##Name(llvm_string_frame* frame, Table* table, const Table::key_type* key) { \
    return frame->own(table->remove(*key)); \
} \
extern "C" void* scpp_llvm_cardinality_count_##Name(llvm_string_frame* frame, const Table* table) { \
    return frame->own(static_cast<int64_t>(table->size())); \
} \
extern "C" void* scpp_llvm_cardinality_empty_##Name(llvm_string_frame* frame, const Table* table) { \
    return frame->own(!table->size()); \
} \
extern "C" int64_t scpp_llvm_limit_##Name(const void* value) { \
    return static_cast<const Table*>(value)->physical_size(); \
} \
extern "C" void* scpp_llvm_next_key_##Name(llvm_string_frame* frame, const void* value, int64_t* pos, int64_t limit) { \
    auto* entry = static_cast<const Table*>(value)->iteration_select(*pos, limit); \
    if (!entry) return nullptr; \
    auto* key = frame->own(entry->key); \
    ++*pos; \
    return key; \
} \
extern "C" void* scpp_llvm_nested_slot_##Name(Table* table, const Table::key_type* key) { \
    const auto slot = table->locate(*key).position; \
    if (slot != UINT32_MAX) return &table->at_slot(slot).value; \
    throw std::out_of_range("hash_missing_key"); \
} \
extern "C" void* scpp_llvm_iteration_slot_##Name(Table* value, const int64_t* pos) { \
    return &Table::iteration_reference(value, *pos); \
} \
extern "C" void* scpp_llvm_current_##Name(llvm_string_frame* frame, const void* value, const int64_t* pos) { \
    auto& table = *static_cast<const Table*>(value); \
    if (*pos <= 0 || uint64_t(*pos) > table.physical_size() || !table.live[*pos - 1]) throw std::out_of_range("iteration_bounds"); \
    return frame->own(table.at_slot(*pos - 1).value); \
} \
 \
extern "C" void* scpp_llvm_isset_##Name(llvm_string_frame* frame, const Table* source, const Table::key_type* key) { \
    auto* entry = source->find(*key); \
    return frame->own(entry && llvm_hash_value_present(*entry)); \
}

template<class Table> int64_t llvm_next_hash_key(const Table* table) {
    int64_t position = 0, maximum = -1;
    const auto limit = table->physical_size();
    while (const auto* entry = table->iteration_select(position, limit)) {
        maximum = std::max(maximum, entry->key);
        ++position;
    }
    if (maximum == INT64_MAX) throw std::overflow_error("hash_append_key_overflow");
    return maximum + 1;
}

#define SCPP_LLVM_APPEND_INT_HASH(Name, Table) \
extern "C" void scpp_llvm_push_##Name(Table* table, const Table::value_type* value) { \
    table->set(llvm_next_hash_key(table), *value); \
} \
extern "C" void scpp_llvm_push_take_##Name(Table* table, Table::value_type* value) { \
    table->set(llvm_next_hash_key(table), std::move(*value)); \
}
