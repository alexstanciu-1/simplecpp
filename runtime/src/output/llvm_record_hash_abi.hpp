// Included by llvm_record.cpp after the record storage implementation.
#define SCPP_RECORD_HASH_ABI(H, K) \
SCPP_LLVM_NESTED_TYPE(H, H) \
extern "C" void scpp_llvm_record_add_##H(void* owner) { llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<H>)); } \
extern "C" void scpp_llvm_reserve_##H(H* value, const int64_t* count) { value->reserve(*count); } \
extern "C" void scpp_llvm_clear_##H(H* value) { *value = H{}; } \
extern "C" void* scpp_llvm_empty_##H(llvm_string_frame* frame) { return frame->own(H{}); } \
extern "C" void* scpp_llvm_copy_##H(llvm_string_frame* frame, const H* value) { return frame->own(*value); } \
extern "C" void* scpp_llvm_take_##H(llvm_string_frame* frame, H* value) { return frame->own(std::move(*value)); } \
extern "C" void scpp_llvm_store_##H(H* target, const H* value) { *target = *value; } \
extern "C" void scpp_llvm_assign_move_##H(H* target, H* value) { *target = std::move(*value); } \
extern "C" void* scpp_llvm_call_result_take_##H(llvm_string_frame* frame, H* (*body)(llvm_string_frame*, void*), void* args) { llvm_string_frame local; return frame->own(std::move(*body(&local, args))); } \
extern "C" void* scpp_llvm_call_result_##H(llvm_string_frame* frame, H* (*body)(llvm_string_frame*, void*), void* args) { llvm_string_frame local; return frame->own(*body(&local, args)); } \
extern "C" void scpp_llvm_insert_literal_##H(H* value, const K* key, const record* item) { \
    value->insert_literal(*key, *item); \
} \
extern "C" void scpp_llvm_set_##H(H* value, const K* key, const record* item) { value->set(*key, *item); } \
extern "C" void* scpp_llvm_get_##H(llvm_string_frame* frame, const H* value, const K* key) { return frame->own(H::read(*value->values[value->slots.at(*key)].entry)); } \
extern "C" void* scpp_llvm_lookup_##H(llvm_string_frame* frame, const H* value, const K* key) { return value->slots.has(*key) ? scpp_llvm_get_##H(frame, value, key) : nullptr; } \
extern "C" void* scpp_llvm_has_##H(llvm_string_frame* frame, const H* value, const K* key) { return frame->own(bool(value->slots.has(*key))); } \
extern "C" void* scpp_llvm_remove_##H(llvm_string_frame* frame, H* value, const K* key) { return frame->own(value->remove(*key)); } \
extern "C" void* scpp_llvm_cardinality_count_##H(llvm_string_frame* frame, const H* value) { return frame->own(static_cast<int64_t>(value->slots.size())); } \
extern "C" void* scpp_llvm_cardinality_empty_##H(llvm_string_frame* frame, const H* value) { return frame->own(value->slots.size() == 0); } \
extern "C" int64_t scpp_llvm_limit_##H(const H* value) { return value->slots.iteration_limit(); } \
extern "C" void* scpp_llvm_next_key_##H(llvm_string_frame* frame, const H* value, int64_t* pos, int64_t limit) { K key{}; return value->slots.iteration_next_key(*pos, limit, key) ? frame->own(std::move(key)) : nullptr; } \
extern "C" void* scpp_llvm_iteration_slot_##H(H* value, const int64_t* pos) { return &H::address(*value->values[value->slots.iteration_current_value(*pos)].entry); } \
extern "C" void* scpp_llvm_current_##H(llvm_string_frame* frame, const H* value, const int64_t* pos) { return frame->own(H::read(*value->values[value->slots.iteration_current_value(*pos)].entry)); }
