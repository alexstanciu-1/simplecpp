#pragma once
#include "llvm_vector_operations.hpp"
#include "llvm_collection_field.hpp"

#define SCPP_LLVM_VALUE_VECTOR(Name, Element) \
SCPP_LLVM_NESTED_TYPE(Name, std::vector<Element>) \
extern "C" void* scpp_llvm_capacity_##Name(llvm_string_frame* frame, const std::vector<Element>* v) { return frame->own(static_cast<int64_t>(v->capacity())); } \
extern "C" void* scpp_llvm_has_##Name(llvm_string_frame* frame, const std::vector<Element>* v, const int64_t* i) { return frame->own(*i >= 0 && uint64_t(*i) < v->size()); } \
extern "C" void scpp_llvm_clear_##Name(llvm_string_frame*, std::vector<Element>* v) { while (!v->empty()) v->pop_back(); } \
extern "C" void scpp_llvm_reserve_##Name(llvm_string_frame*, std::vector<Element>* v, const int64_t* n) { llvm_vector_capacity(*v, *n, false); } \
extern "C" void scpp_llvm_compact_##Name(llvm_string_frame*, std::vector<Element>* v, const int64_t* n) { llvm_vector_capacity(*v, n ? *n : static_cast<int64_t>(v->size()), true); } \
extern "C" void* scpp_llvm_remove_##Name(llvm_string_frame* frame, std::vector<Element>* v, const int64_t* i) { return frame->own(llvm_vector_remove(*v, *i)); } \
extern "C" void scpp_llvm_resize_##Name(llvm_string_frame*, std::vector<Element>* v, const int64_t* n, const Element* fill) { llvm_vector_resize(*v, *n, *fill); } \
extern "C" void* scpp_llvm_filled_##Name(llvm_string_frame* frame, const int64_t* n, const Element* fill) { std::vector<Element> v; llvm_vector_resize(v, *n, *fill); return frame->own(std::move(v)); } \
extern "C" void* scpp_llvm_call_result_take_##Name(llvm_string_frame* frame, std::vector<Element>* (*body)(llvm_string_frame*, void*), void* args) { llvm_string_frame local; return frame->own(std::move(*body(&local, args))); } \
extern "C" void scpp_llvm_assign_move_##Name(std::vector<Element>* dst, std::vector<Element>* src) { *dst = std::move(*src); } \
extern "C" void scpp_llvm_record_add_##Name(void* owner) { \
    llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<std::vector<Element>>)); \
} \
extern "C" void* scpp_llvm_empty_##Name(llvm_string_frame* frame) { \
    return frame->own(std::vector<Element>{}); \
} \
extern "C" void* scpp_llvm_copy_##Name(llvm_string_frame* frame, const std::vector<Element>* source) { \
    return frame->own(*source); \
} \
extern "C" void* scpp_llvm_take_##Name(llvm_string_frame* frame, std::vector<Element>* source) { \
    return frame->own(std::move(*source)); \
} \
extern "C" void scpp_llvm_store_##Name(std::vector<Element>* dest, const std::vector<Element>* source) { \
    if (dest != source) std::vector<Element>(*source).swap(*dest); \
} \
extern "C" void scpp_llvm_push_##Name(std::vector<Element>* dest, const Element* item) { \
    if (!dest->capacity()) dest->reserve(4); \
    dest->push_back(*item); \
} \
extern "C" void scpp_llvm_push_take_##Name(std::vector<Element>* dest, Element* item) { \
    if (!dest->capacity()) dest->reserve(4); \
    dest->push_back(std::move(*item)); \
} \
extern "C" void scpp_llvm_set_take_##Name(std::vector<Element>* dest, const int64_t* index, Element* item) { \
    (*dest)[scpp::detail::vector_index(*index, dest->size())] = std::move(*item); \
} \
extern "C" void scpp_llvm_set_##Name(std::vector<Element>* dest, const int64_t* index, const Element* item) { \
    llvm_assign_collection_field((*dest)[scpp::detail::vector_index(*index, dest->size())], *item); \
} \
extern "C" void* scpp_llvm_nested_slot_##Name(std::vector<Element>* value, const int64_t* index) { return &(*value)[scpp::detail::vector_index(*index, value->size())]; } \
extern "C" void* scpp_llvm_iteration_slot_##Name(std::vector<Element>* source, const int64_t* index) { \
    return &(*source)[scpp::detail::vector_index(*index, source->size())]; \
} \
extern "C" void* scpp_llvm_get_##Name(llvm_string_frame* frame, const std::vector<Element>* source, const int64_t* index) { \
    return frame->own((*source)[scpp::detail::vector_index(*index, source->size())]); \
} \
extern "C" void* scpp_llvm_cardinality_count_##Name(llvm_string_frame* frame, const std::vector<Element>* source) { \
    return frame->own(static_cast<int64_t>(source->size())); \
} \
extern "C" void* scpp_llvm_cardinality_empty_##Name(llvm_string_frame* frame, const std::vector<Element>* source) { \
    return frame->own(source->empty()); \
} \
extern "C" void* scpp_llvm_call_result_##Name(llvm_string_frame* frame, std::vector<Element>* (*body)(llvm_string_frame*, void*), void* args) { \
    llvm_string_frame callee; \
    return frame->own(*body(&callee, args)); \
} \
extern "C" void* scpp_llvm_lookup_##Name(llvm_string_frame* frame, const std::vector<Element>* source, const int64_t* index) { \
    if (*index < 0 || static_cast<uint64_t>(*index) >= source->size()) return nullptr; \
    return frame->own((*source)[*index]); \
}
