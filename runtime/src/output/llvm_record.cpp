#include "string_frame.hpp"
#include "llvm_collection_field.hpp"
#include <scpp/string/type.hpp>
#include <scpp/owner_access.hpp>
#include <algorithm>
#include <cstdint>
#include <variant>
#include <string>
#include <optional>
#include <scpp/hashes.hpp>
#include "../sequence/vector_buffer.hpp"

// Layout is private to the declaring module. IR calls typed field accessors
// by symbol, so changing a field's offset never embeds a stale caller offset.
struct fields;
using record = std::shared_ptr<fields>;

// An embedded struct owns its fields. Assignment updates the existing slots so
// a live reference to a descendant continues to name that descendant.
struct embedded_record {
    record value;
    explicit embedded_record(const record& source);
    embedded_record(const embedded_record& source);
    embedded_record& operator=(const embedded_record& source);
    embedded_record(embedded_record&&) noexcept = default;
};
using field = std::variant<int64_t, scpp::string, embedded_record, llvm_collection_field>;
struct method_slot { const void* key; void (*implementation)(); };
struct fields : std::vector<field> {
    const method_slot* methods = nullptr;
    int64_t method_count = 0;
};
extern "C" void scpp_llvm_record_bind(record* owner, const method_slot* table, int64_t count) {
    (*owner)->methods = table;
    (*owner)->method_count = count;
}
using method_pointer = void (*)();
extern "C" method_pointer scpp_llvm_record_method(const record* owner, const void* key) {
    if (!*owner) scpp::throw_empty_owner();
    for (int64_t i = 0; i < (*owner)->method_count; ++i) {
        const auto& slot = (*owner)->methods[i];
        if (slot.key == key) return slot.implementation;
    }
    throw std::logic_error("unbound_interface_method");
}

embedded_record::embedded_record(const record& source) : value(std::make_shared<fields>(*source)) {}
embedded_record::embedded_record(const embedded_record& source) : embedded_record(source.value) {}
embedded_record& embedded_record::operator=(const embedded_record& source) {
    if (this != &source) std::copy(source.value->begin(), source.value->end(), value->begin());
    return *this;
}

void llvm_record_add_collection(void* owner, llvm_collection_field value) {
    (*static_cast<record*>(owner))->emplace_back(std::move(value));
}
extern "C" void* scpp_llvm_record_collection(record* owner, uint64_t index) {
    if (!*owner) scpp::throw_empty_owner();
    auto& slot = std::get<llvm_collection_field>((**owner)[index]);
    return slot.address(slot.storage);
}
extern "C" void scpp_llvm_record_add_inline_record(record* target, const record* initial) {
    (*target)->emplace_back(std::in_place_type<embedded_record>, *initial);
}
extern "C" void* scpp_llvm_record_inline_record(record* target, uint64_t index) {
    if (!*target) scpp::throw_empty_owner();
    return &std::get<embedded_record>((**target)[index]).value;
}
extern "C" void* scpp_llvm_empty_class_record(llvm_string_frame* frame) {
    return frame->own(record{});
}
extern "C" const record* scpp_llvm_require_class_record(const record* value) {
    if (!*value) scpp::throw_empty_owner();
    return value;
}
extern "C" int scpp_llvm_truth_class_record(const record* value) { return bool(*value); }
extern "C" void* scpp_llvm_present_class_record(llvm_string_frame* frame, const record* value) { return frame->own(bool(*value)); }
extern "C" void* scpp_llvm_not_class_record(llvm_string_frame* frame, const record* value) { return frame->own(!*value); }
extern "C" void* scpp_llvm_record_identity(llvm_string_frame* frame, const record* left, const record* right, int negate) {
    const bool equal = (left ? left->get() : nullptr) == (right ? right->get() : nullptr);
    return frame->own(equal != bool(negate));
}
extern "C" void* scpp_llvm_record_new(llvm_string_frame* frame) {
    return frame->own(std::make_shared<fields>());
}
extern "C" void scpp_llvm_record_add_int(record* value, int64_t initial) {
    (*value)->emplace_back(initial);
}
extern "C" void scpp_llvm_record_add_string(record* value, const char* bytes, int64_t length) {
    (*value)->emplace_back(std::in_place_type<scpp::string>, bytes, length);
}
extern "C" void* scpp_llvm_record_int(record* value, uint64_t index) {
    scpp_llvm_require_class_record(value);
    return &std::get<int64_t>((**value)[index]);
}
extern "C" void* scpp_llvm_record_string(record* value, uint64_t index) {
    scpp_llvm_require_class_record(value);
    return &std::get<scpp::string>((**value)[index]);
}
extern "C" void* scpp_llvm_copy_inline_record(llvm_string_frame* frame, const record* value) {
    return frame->own(std::make_shared<fields>(**value));
}
extern "C" void* scpp_llvm_copy_class_record(llvm_string_frame* frame, const record* value) {
    return frame->own(*value);
}
extern "C" void scpp_llvm_store_inline_record(record* target, const record* value) {
    // All slots in this nominal layout already exist. Preserve their addresses.
    if (*target != *value) std::copy((*value)->begin(), (*value)->end(), (*target)->begin());
}
extern "C" void scpp_llvm_store_class_record(record* target, const record* value) { *target = *value; }
extern "C" void* scpp_llvm_take_inline_record(llvm_string_frame* frame, record* value) { return frame->own(std::move(*value)); }
extern "C" void* scpp_llvm_take_class_record(llvm_string_frame* frame, record* value) { return frame->own(std::move(*value)); }
extern "C" void* scpp_llvm_call_result_inline_record(llvm_string_frame* frame, record* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return scpp_llvm_copy_inline_record(frame, body(&callee, args));
}
extern "C" void* scpp_llvm_call_result_class_record(llvm_string_frame* frame, record* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return scpp_llvm_copy_class_record(frame, body(&callee, args));
}

// Collection bridges share storage across nominal struct types. Preparation checks
// the element type; all element copies retain the embedded struct's value semantics.
using record_vector = std::vector<embedded_record>;
// The published hash owns keys, insertion order, deletion holes and traversal.
struct record_hash {
    struct slot {
        std::optional<embedded_record> entry;
        int64_t next_free = -1;
    };
    scpp::hash_int64_string slots;
    std::vector<slot> values;
    int64_t first_free = -1;

    record_hash() = default;
    record_hash(const record_hash&) = default;
    record_hash(record_hash&& other) noexcept
        : slots(std::move(other.slots)), values(std::move(other.values)),
          first_free(std::exchange(other.first_free, -1)) {}
    record_hash& operator=(record_hash other) noexcept {
        slots = std::move(other.slots);
        values = std::move(other.values);
        first_free = other.first_free;
        return *this;
    }

    void set(const scpp::string& key, const record& item) {
        if (slots.has(key)) {
            scpp_llvm_store_inline_record(&values[slots.at(key)].entry->value, &item);
            return;
        }
        // Physical hash positions govern iteration. Value slots may be reused
        // immediately, even while a reader is advancing over deletion holes.
        bool grow = first_free < 0;
        auto index = grow ? static_cast<int64_t>(values.size()) : first_free;
        if (grow) values.emplace_back();
        try {
            values[index].entry.emplace(item);
            slots.set(key, index);
        } catch (...) {
            values[index].entry.reset();
            if (grow) values.pop_back();
            throw;
        }
        if (!grow) first_free = values[index].next_free;
    }

    bool remove(const scpp::string& key) {
        if (!slots.has(key)) return false;
        const auto index = slots.at(key);
        slots.remove(key);
        values[index].entry.reset();
        values[index].next_free = first_free;
        first_free = index;
        return true;
    }
};

extern "C" void scpp_llvm_record_add_vector_inline_record(void* owner) {
    llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<record_vector>));
}
extern "C" void scpp_llvm_record_add_hash_inline_record_string(void* owner) {
    llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<record_hash>));
}
extern "C" void scpp_llvm_push_vector_inline_record(record_vector* values, const record* item) {
    values->emplace_back(*item);
}
extern "C" void scpp_llvm_set_vector_inline_record(record_vector* values, const int64_t* index, const record* item) {
    auto& slot = (*values)[scpp::detail::vector_index(*index, values->size())];
    scpp_llvm_store_inline_record(&slot.value, item);
}
extern "C" void* scpp_llvm_get_vector_inline_record(llvm_string_frame* frame, const record_vector* values, const int64_t* index) {
    return scpp_llvm_copy_inline_record(frame, &(*values)[scpp::detail::vector_index(*index, values->size())].value);
}
extern "C" void scpp_llvm_set_hash_inline_record_string(record_hash* values, const scpp::string* key, const record* item) {
    values->set(*key, *item);
}
extern "C" void* scpp_llvm_get_hash_inline_record_string(llvm_string_frame* frame, const record_hash* values, const scpp::string* key) {
    return scpp_llvm_copy_inline_record(frame, &values->values[values->slots.at(*key)].entry->value);
}
extern "C" void* scpp_llvm_empty_vector_inline_record(llvm_string_frame* frame) {
    return frame->own(record_vector{});
}
extern "C" void* scpp_llvm_copy_vector_inline_record(llvm_string_frame* frame, const record_vector* source) {
    return frame->own(*source);
}
extern "C" void* scpp_llvm_take_vector_inline_record(llvm_string_frame* frame, record_vector* source) {
    return frame->own(std::move(*source));
}
extern "C" void scpp_llvm_store_vector_inline_record(record_vector* slot, const record_vector* value) {
    *slot = *value;
}
extern "C" void* scpp_llvm_cardinality_count_vector_inline_record(llvm_string_frame* frame, const record_vector* source) {
    return frame->own(static_cast<int64_t>(source->size()));
}
extern "C" void* scpp_llvm_cardinality_empty_vector_inline_record(llvm_string_frame* frame, const record_vector* source) {
    return frame->own(source->empty());
}
extern "C" void* scpp_llvm_call_result_vector_inline_record(llvm_string_frame* frame, record_vector* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return frame->own(*body(&callee, args));
}
extern "C" void* scpp_llvm_empty_hash_inline_record_string(llvm_string_frame* frame) {
    return frame->own(record_hash{});
}
extern "C" void* scpp_llvm_copy_hash_inline_record_string(llvm_string_frame* frame, const record_hash* source) {
    return frame->own(*source);
}
extern "C" void* scpp_llvm_take_hash_inline_record_string(llvm_string_frame* frame, record_hash* source) {
    return frame->own(std::move(*source));
}
extern "C" void scpp_llvm_store_hash_inline_record_string(record_hash* slot, const record_hash* value) {
    *slot = *value;
}
extern "C" void* scpp_llvm_cardinality_count_hash_inline_record_string(llvm_string_frame* frame, const record_hash* source) {
    return frame->own(static_cast<int64_t>(source->slots.size()));
}
extern "C" void* scpp_llvm_cardinality_empty_hash_inline_record_string(llvm_string_frame* frame, const record_hash* source) {
    return frame->own(source->slots.size() == 0);
}
extern "C" void* scpp_llvm_call_result_hash_inline_record_string(llvm_string_frame* frame, record_hash* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return frame->own(*body(&callee, args));
}
extern "C" void* scpp_llvm_has_hash_inline_record_string(llvm_string_frame* frame, const record_hash* values, const scpp::string* key) {
    return frame->own(bool(values->slots.has(*key)));
}
extern "C" void* scpp_llvm_remove_hash_inline_record_string(llvm_string_frame* frame, record_hash* values, const scpp::string* key) {
    return frame->own(values->remove(*key));
}

extern "C" int64_t scpp_llvm_limit_hash_inline_record_string(const record_hash* value) {
    return value->slots.iteration_limit();
}
extern "C" void* scpp_llvm_next_key_hash_inline_record_string(llvm_string_frame* frame, const record_hash* value,
        int64_t* position, int64_t limit) {
    scpp::string key;
    if (!value->slots.iteration_next_key(*position, limit, key)) return nullptr;
    return frame->own(std::move(key));
}
extern "C" void* scpp_llvm_current_hash_inline_record_string(llvm_string_frame* frame, const record_hash* value, const int64_t* position) {
    const auto index = value->slots.iteration_current_value(*position);
    return scpp_llvm_copy_inline_record(frame, &value->values[index].entry->value);
}
