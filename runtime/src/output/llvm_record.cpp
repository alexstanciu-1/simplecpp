#include "string_frame.hpp"
#include "llvm_take_slot.hpp"
#include "llvm_collection_field.hpp"
#include "llvm_value_hash_abi.hpp"
#include <scpp/string/type.hpp>
#include <scpp/owner_access.hpp>
#include <scpp/exception.hpp>
#include <scpp/value_error.hpp>
#include <scpp/fixed_array.hpp>
#ifdef SCPP_LLVM_MT_SEGMENTS
#include <scpp/mt_segments.hpp>
#endif
#include <cstring>
#include <algorithm>
#include <cstdint>
#include <variant>
#include <type_traits>
#include <string>
#include <optional>
#include <scpp/hashes.hpp>
#include "llvm_shared_key.hpp"
#include <scpp/vectors.hpp>
#include "llvm_value_vector_abi.hpp"

// Layout is private to the declaring module. IR calls typed field accessors
// by symbol, so changing a field's offset never embeds a stale caller offset.
struct fields;
using record = std::shared_ptr<fields>;
using observer = std::weak_ptr<fields>;

// An embedded struct owns its fields. Assignment updates the existing slots so
// a live reference to a descendant continues to name that descendant.
struct embedded_record {
    record value;
    explicit embedded_record(const record& source);
    explicit embedded_record(record&& initial) noexcept : value(std::move(initial)) {}
    embedded_record(const embedded_record& source);
    embedded_record& operator=(const embedded_record& source);
    embedded_record(embedded_record&&) noexcept = default;
};
struct quantity_words { int64_t values[3]; };
static_assert(sizeof(quantity_words) <= sizeof(std::vector<uint8_t>));
using field = std::variant<int64_t, scpp::string, embedded_record, llvm_collection_field, double, bool, uint8_t, record, observer, std::vector<uint8_t>,
    int8_t, int16_t, uint16_t, int32_t, uint32_t, uint64_t, quantity_words>;
struct method_slot { const void* key; void (*implementation)(); };
// A completed subobject remembers the dispatch table visible in its destructor.
// Instances without authored cleanup allocate no phase entries.
struct cleanup_phase {
    size_t extent;
    const method_slot* methods;
    int64_t method_count;
    void (*invoke)(record*);
    std::shared_ptr<const cleanup_phase> base;
};
struct fields : std::vector<field> {
    bool observable_teardown = false;
    const method_slot* methods = nullptr;
    int64_t method_count = 0;
    std::shared_ptr<const cleanup_phase> cleanup;

    ~fields() noexcept {
        record receiver(record{}, this);
        for (auto phase = cleanup; phase; phase = phase->base) {
            while (size() > phase->extent) pop_back();
            methods = phase->methods;
            method_count = phase->method_count;
            phase->invoke(&receiver);
        }
        while (!empty()) pop_back();
    }
};
extern "C" void scpp_llvm_record_complete(record* owner, void (*invoke)(record*)) {
    auto& value = **owner;
    value.observable_teardown = true;
    value.cleanup = std::make_shared<cleanup_phase>(cleanup_phase{
        value.size(), value.methods, value.method_count, invoke, value.cleanup});
}
extern "C" void scpp_llvm_record_bind(record* owner, const method_slot* table, int64_t count) {
    (*owner)->methods = table;
    (*owner)->method_count = count;
}
extern "C" void scpp_llvm_invalid_enum() { throw std::runtime_error("Invalid value for enum helper"); }
using method_pointer = void (*)();
extern "C" method_pointer scpp_llvm_record_method(const record* owner, const void* key) {
    if (!*owner) scpp::throw_empty_owner();
    for (int64_t i = 0; i < (*owner)->method_count; ++i) {
        const auto& slot = (*owner)->methods[i];
        if (slot.key == key) return slot.implementation;
    }
    throw std::logic_error("unbound_interface_method");
}

// The core Stringable prototype has no source unit to publish these identities.
extern "C" const unsigned char scpp_llvm_stringable_type = 0;
extern "C" const unsigned char scpp_llvm_stringable_format_slot = 0;
extern "C" void* scpp_llvm_stringable_format(llvm_string_frame* frame, const record* owner) {
    using formatter = void* (*)(llvm_string_frame*, const record*);
    auto format = reinterpret_cast<formatter>(scpp_llvm_record_method(owner, &scpp_llvm_stringable_format_slot));
    return format(frame, owner);
}

static bool record_matches(const record& owner, const void* key) {
    if (!owner) return false;
    if (!key) return true;
    for (int64_t i = 0; i < owner->method_count; ++i) {
        if (owner->methods[i].key == key) return true;
    }
    return false;
}
// A root Exception view owns the original record. The record weakly observes the
// live view so repeated conversions share identity without extending either lifetime.
struct source_error_control;
struct source_error_fields : fields {
    scpp::string file;
    int64_t line{};
    source_error_control* view{};
};
struct source_error_payload : scpp::exception_payload {
    record owner;
    source_error_payload(const record& value, const source_error_fields& error)
        : scpp::exception_payload(scpp::string{"Exception", 9}, error.line, error.file), owner(value) {}
};
struct source_error_control : scpp::application_control {
    std::optional<source_error_payload> payload;
    explicit source_error_control(const record& owner, const source_error_fields& error)
        : application_control(operations), payload(std::in_place, owner, error) {}
    static const lifecycle operations;
};
const scpp::application_control::lifecycle source_error_control::operations{
        [](application_control* control) noexcept {
            auto* self = static_cast<source_error_control*>(control);
            static_cast<source_error_fields&>(*self->payload->owner).view = nullptr;
            self->payload.reset();
        },
        [](application_control* control) noexcept { delete static_cast<source_error_control*>(control); }
};
extern "C" void* scpp_llvm_exception_record_new(llvm_string_frame* frame) {
    return frame->own(record(std::make_shared<source_error_fields>()));
}
extern "C" void scpp_llvm_exception_record_site(record* value, int64_t line, const scpp::string* file) {
    auto& error = static_cast<source_error_fields&>(**value);
    error.file = *file;
    error.line = line;
}
extern "C" void* scpp_llvm_exception_view(llvm_string_frame* frame, const record* value) {
    scpp::exception root;
    if (*value) {
        auto& error = static_cast<source_error_fields&>(**value);
        if (error.view) error.view->retain_strong();
        else error.view = new source_error_control(*value, error);
        root.ptr = error.view;
        root.view = &*error.view->payload;
    }
    return frame->own(std::move(root));
}
extern "C" void* scpp_llvm_exception_match(llvm_string_frame* frame, const scpp::exception* error, const void* key) {
    const auto* source = dynamic_cast<const source_error_payload*>(error->view);
    return source && record_matches(source->owner, key) ? frame->own(source->owner) : nullptr;
}
extern "C" void* scpp_llvm_record_test(llvm_string_frame* frame, const record* owner, const void* key) {
    return frame->own(record_matches(*owner, key));
}
extern "C" void* scpp_llvm_record_cast(llvm_string_frame* frame, const record* owner, const void* key) {
    if (!record_matches(*owner, key)) scpp::throw_invalid_object_cast();
    return frame->own(*owner);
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
    (*target)->observable_teardown |= (*initial)->observable_teardown;
    (*target)->emplace_back(std::in_place_type<embedded_record>, *initial);
}
extern "C" void scpp_llvm_record_adopt_inline_record(record* target, record* initial) {
    (*target)->observable_teardown |= (*initial)->observable_teardown;
    (*target)->emplace_back(std::in_place_type<embedded_record>, std::move(*initial));
}
// Keep every moved-from member addressable until the source destructor has finished.
static record move_record_members(fields& source) {
    auto result = std::make_shared<fields>();
    result->reserve(source.size());
    for (field& slot : source) {
        result->emplace_back(std::visit([](auto& value) -> field {
            using T = std::decay_t<decltype(value)>;
            if constexpr (std::is_same_v<T, embedded_record>) {
                return embedded_record(move_record_members(*value.value));
            } else if constexpr (std::is_same_v<T, llvm_collection_field>) {
                return value.move_value(value.storage);
            } else if constexpr (std::is_same_v<T, std::vector<uint8_t>>) {
                // Fixed arrays have inline value semantics in the generated C++ layout.
                return value;
            } else {
                return std::move(value);
            }
        }, slot));
    }
    result->methods = source.methods;
    result->method_count = source.method_count;
    result->observable_teardown = source.observable_teardown;
    result->cleanup = source.cleanup;
    return result;
}
extern "C" void scpp_llvm_move_captured_record(llvm_string_frame* frame, record* selected) {
    if (!(*selected)->observable_teardown) return;
    auto moved = move_record_members(**selected);
    frame->own(std::exchange(*selected, std::move(moved)));
}
extern "C" void* scpp_llvm_stage_inline_record(llvm_string_frame* frame, record* input) {
    if (!(*input)->observable_teardown) return input;
    return frame->own(move_record_members(**input));
}
extern "C" void scpp_llvm_record_move_data_member(record* target, record* input) {
    if (!(*input)->observable_teardown) {
        scpp_llvm_record_adopt_inline_record(target, input);
        return;
    }
    (*target)->observable_teardown = true;
    (*target)->emplace_back(std::in_place_type<embedded_record>, move_record_members(**input));
}
extern "C" void* scpp_llvm_record_inline_record(record* target, uint64_t index) {
    if (!*target) scpp::throw_empty_owner();
    return &std::get<embedded_record>((**target)[index]).value;
}
extern "C" void* scpp_llvm_empty_class_record(llvm_string_frame* frame) {
    return frame->own(record{});
}
extern "C" const void* scpp_llvm_record_address(const record* value) { return value->get(); }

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
extern "C" void scpp_llvm_record_reserve(record* owner, int64_t count) {
    (*owner)->reserve(count);
}
extern "C" void* scpp_llvm_record_missing_default(llvm_string_frame*) {
    throw std::logic_error("record_requires_constructor_arguments");
}
// A zero-length dimension still occupies an addressable byte. Bounds use the logical extent.
extern "C" void* scpp_llvm_fixed_buffer(llvm_string_frame* frame, int64_t bytes, const void* source) {
    auto* buffer = static_cast<std::vector<uint8_t>*>(frame->own(std::vector<uint8_t>(bytes)));
    if (source) std::memcpy(buffer->data(), source, bytes);
    return buffer->data();
}
extern "C" void* scpp_llvm_fixed_at(uint8_t* base, int64_t index, int64_t extent, int64_t width) {
    return base + scpp::fixed_array_index(index, extent) * width;
}
extern "C" void scpp_llvm_record_add_fixed(record* owner, int64_t bytes) {
    (*owner)->emplace_back(std::in_place_type<std::vector<uint8_t>>, bytes);
}
extern "C" void* scpp_llvm_record_fixed(record* owner, int64_t index) {
    if (!*owner) scpp::throw_empty_owner();
    return std::get<std::vector<uint8_t>>((*owner)->at(index)).data();
}
extern "C" void* scpp_llvm_record_new(llvm_string_frame* frame) {
    return frame->own(std::make_shared<fields>());
}
// Provider-private three-word layout. Variant copy/move retains value semantics.
extern "C" void* scpp_llvm_record_add_words(record* value) {
    (*value)->emplace_back(quantity_words{});
    return std::get<quantity_words>((**value)[0]).values;
}
extern "C" void* scpp_llvm_record_words(record* value) {
    scpp_llvm_require_class_record(value);
    return std::get<quantity_words>((**value)[0]).values;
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
extern "C" void scpp_llvm_record_add_float(record* value, double initial) {
    (*value)->emplace_back(initial);
}
extern "C" void scpp_llvm_record_add_bool(record* value, int32_t initial) {
    (*value)->emplace_back(initial != 0);
}
extern "C" void scpp_llvm_record_add_byte(record* value, int32_t initial) {
    (*value)->emplace_back(static_cast<uint8_t>(initial));
}
// Keep each field in its native width so a borrowed reference uses the same slot ABI as a local.
#define LLVM_INTEGER_FIELD(name, type) \
    extern "C" void scpp_llvm_record_add_##name(record* value, int64_t initial) { \
        (*value)->emplace_back(std::in_place_type<type>, static_cast<type>(initial)); \
    } \
    extern "C" void* scpp_llvm_record_##name(record* value, uint64_t index) { \
        scpp_llvm_require_class_record(value); \
        return &std::get<type>((**value)[index]); \
    }
LLVM_INTEGER_FIELD(int8, int8_t)
LLVM_INTEGER_FIELD(int16, int16_t)
LLVM_INTEGER_FIELD(uint16, uint16_t)
LLVM_INTEGER_FIELD(int32, int32_t)
LLVM_INTEGER_FIELD(uint32, uint32_t)
LLVM_INTEGER_FIELD(uint64, uint64_t)
#undef LLVM_INTEGER_FIELD
extern "C" void scpp_llvm_record_add_class_record(record* value) {
    (*value)->emplace_back(std::in_place_type<record>);
}
extern "C" void scpp_llvm_record_add_weak_record(record* value) {
    (*value)->emplace_back(std::in_place_type<observer>);
}
extern "C" void* scpp_llvm_record_class_record(record* value, uint64_t index) {
    scpp_llvm_require_class_record(value);
    return &std::get<record>((**value)[index]);
}
extern "C" void* scpp_llvm_record_weak_record(record* value, uint64_t index) {
    scpp_llvm_require_class_record(value);
    return &std::get<observer>((**value)[index]);
}
extern "C" void* scpp_llvm_weak_record(llvm_string_frame* frame, const record* source) {
    return frame->own(observer(*source));
}
extern "C" void* scpp_llvm_lock_record(llvm_string_frame* frame, const observer* source) {
    return frame->own(source->lock());
}
extern "C" void* scpp_llvm_weak_record_is_empty(llvm_string_frame* frame, const observer* source) {
    const observer empty;
    return frame->own(!source->owner_before(empty) && !empty.owner_before(*source));
}
extern "C" void* scpp_llvm_empty_weak_record(llvm_string_frame* frame) {
    return frame->own(observer{});
}
extern "C" void* scpp_llvm_copy_weak_record(llvm_string_frame* frame, const observer* source) {
    return frame->own(*source);
}
extern "C" void* scpp_llvm_take_weak_record(llvm_string_frame* frame, observer* source) {
    return frame->own(std::move(*source));
}
extern "C" void scpp_llvm_assign_move_weak_record(observer* target, observer* source) { *target = std::move(*source); }
extern "C" void scpp_llvm_store_weak_record(observer* target, const observer* source) {
    *target = *source;
}
extern "C" void* scpp_llvm_call_result_weak_record(llvm_string_frame* frame, observer* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return frame->own(*body(&callee, args));
}
extern "C" void* scpp_llvm_record_float(record* value, uint64_t index) {
    scpp_llvm_require_class_record(value);
    return &std::get<double>((**value)[index]);
}
extern "C" void* scpp_llvm_record_bool(record* value, uint64_t index) {
    scpp_llvm_require_class_record(value);
    return &std::get<bool>((**value)[index]);
}
extern "C" void* scpp_llvm_record_byte(record* value, uint64_t index) {
    scpp_llvm_require_class_record(value);
    return &std::get<uint8_t>((**value)[index]);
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
extern "C" void scpp_llvm_assign_move_class_record(record* target, record* source) { *target = std::move(*source); }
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
// A vector copy owns its slots. Each slot shares its class payload with other handles.
using class_vector = std::vector<record>;

template<>
void llvm_vector_relocate(record_vector& target, embedded_record& item) {
    if (item.value->observable_teardown) target.emplace_back(move_record_members(*item.value));
    else target.emplace_back(std::move(item));
}

// A vector shift and a checked set assign into already constructed member slots.
static void move_assign_record(fields& target, fields& source) {
    if (&target == &source) return;
    for (size_t i = 0; i < source.size(); ++i) {
        std::visit([&](auto& value) {
            using T = std::decay_t<decltype(value)>;
            auto& destination = std::get<T>(target[i]);
            if constexpr (std::is_same_v<T, embedded_record>) {
                move_assign_record(*destination.value, *value.value);
            } else if constexpr (std::is_same_v<T, llvm_collection_field>) {
                destination.move_assign(destination.storage, value.storage);
            } else if constexpr (std::is_same_v<T, std::vector<uint8_t>>) {
                std::copy(value.begin(), value.end(), destination.begin());
            } else {
                destination = std::move(value);
            }
        }, source[i]);
    }
}

// A copied foreach output is initialized on the first successful read and assigned on later reads.
extern "C" void scpp_llvm_publish_iteration_record(record* output, const record* source, int32_t stage_argument) {
    auto selected = std::make_shared<fields>(**source);
    if (!selected->observable_teardown) {
        if (*output) move_assign_record(**output, *selected);
        else *output = std::move(selected);
        return;
    }
    auto argument = stage_argument ? move_record_members(*selected) : std::move(selected);
    if (*output) move_assign_record(**output, *argument);
    else *output = move_record_members(*argument);
}

extern "C" void scpp_llvm_assign_move_inline_record(record* target, record* source) {
    move_assign_record(**target, **source);
}

template<>
bool llvm_vector_remove(record_vector& values, int64_t index) {
    if (index < 0 || uint64_t(index) >= values.size()) return false;
    for (size_t i = static_cast<size_t>(index) + 1; i < values.size(); ++i) {
        move_assign_record(*values[i - 1].value, *values[i].value);
    }
    values.pop_back();
    return true;
}

#define LLVM_RECORD_VECTOR_CAPACITY(Name, Vector) \
extern "C" void* scpp_llvm_call_result_take_##Name(llvm_string_frame* frame, Vector* (*body)(llvm_string_frame*, void*), void* args) { llvm_string_frame local; return frame->own(std::move(*body(&local, args))); } \
extern "C" void scpp_llvm_assign_move_##Name(Vector* dst, Vector* src) { *dst = std::move(*src); } \
extern "C" void scpp_llvm_resize_##Name(llvm_string_frame*, Vector* v, const int64_t* n, const record* fill) { llvm_vector_resize(*v, *n, *fill); } \
extern "C" void* scpp_llvm_filled_##Name(llvm_string_frame* frame, const int64_t* n, const record* fill) { Vector v; llvm_vector_resize(v, *n, *fill); return frame->own(std::move(v)); } \
extern "C" void* scpp_llvm_remove_##Name(llvm_string_frame* frame, Vector* v, const int64_t* i) { return frame->own(llvm_vector_remove(*v, *i)); } \
extern "C" void* scpp_llvm_capacity_##Name(llvm_string_frame* frame, const Vector* v) { return frame->own(static_cast<int64_t>(v->capacity())); } \
extern "C" void* scpp_llvm_has_##Name(llvm_string_frame* frame, const Vector* v, const int64_t* i) { return frame->own(*i >= 0 && uint64_t(*i) < v->size()); } \
extern "C" void scpp_llvm_clear_##Name(llvm_string_frame*, Vector* v) { while (!v->empty()) v->pop_back(); } \
extern "C" void scpp_llvm_reserve_##Name(llvm_string_frame*, Vector* v, const int64_t* n) { llvm_vector_capacity(*v, *n, false); } \
extern "C" void scpp_llvm_compact_##Name(llvm_string_frame*, Vector* v, const int64_t* n) { llvm_vector_capacity(*v, n ? *n : static_cast<int64_t>(v->size()), true); }

LLVM_RECORD_VECTOR_CAPACITY(vector_inline_record, record_vector)
LLVM_RECORD_VECTOR_CAPACITY(vector_class_record, class_vector)
#undef LLVM_RECORD_VECTOR_CAPACITY

SCPP_LLVM_NESTED_TYPE(vector_class_record, class_vector)
SCPP_LLVM_NESTED_TYPE(vector_inline_record, record_vector)

extern "C" void scpp_llvm_record_add_vector_class_record(void* owner) {
    llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<class_vector>));
}
extern "C" void* scpp_llvm_empty_vector_class_record(llvm_string_frame* frame) {
    return frame->own(class_vector{});
}
extern "C" void* scpp_llvm_contains_vector_class_record(llvm_string_frame* frame, const class_vector* source, const record* key) {
    return frame->own(std::find(source->begin(), source->end(), key ? *key : record{}) != source->end());
}
extern "C" void* scpp_llvm_copy_vector_class_record(llvm_string_frame* frame, const class_vector* source) {
    return frame->own(*source);
}
extern "C" void* scpp_llvm_take_vector_class_record(llvm_string_frame* frame, class_vector* source) {
    return frame->own(std::move(*source));
}
extern "C" void scpp_llvm_store_vector_class_record(class_vector* dest, const class_vector* source) {
    if (dest != source) class_vector(*source).swap(*dest);
}
extern "C" void scpp_llvm_push_vector_class_record(class_vector* dest, const record* item) {
    if (dest->empty() && !dest->capacity()) dest->reserve(4);
    dest->push_back(*item);
}
extern "C" void scpp_llvm_set_vector_class_record(class_vector* dest, const int64_t* index, const record* item) {
    (*dest)[scpp::detail::vector_index(*index, dest->size())] = *item;
}
extern "C" void* scpp_llvm_iteration_slot_vector_class_record(class_vector* source, const int64_t* index) {
    return &(*source)[scpp::detail::vector_index(*index, source->size())];
}
extern "C" void* scpp_llvm_get_vector_class_record(llvm_string_frame* frame, const class_vector* source, const int64_t* index) {
    return frame->own((*source)[scpp::detail::vector_index(*index, source->size())]);
}
extern "C" void* scpp_llvm_cardinality_count_vector_class_record(llvm_string_frame* frame, const class_vector* source) {
    return frame->own(static_cast<int64_t>(source->size()));
}
extern "C" void* scpp_llvm_cardinality_empty_vector_class_record(llvm_string_frame* frame, const class_vector* source) {
    return frame->own(source->empty());
}
extern "C" void* scpp_llvm_call_result_vector_class_record(llvm_string_frame* frame, class_vector* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return frame->own(*body(&callee, args));
}

// The published hash owns keys, insertion order, deletion holes and traversal.
template<class Key, class Index, class Entry> struct record_hash {
    using key_type = Key;
    struct slot {
        std::optional<Entry> entry;
        int64_t next_free = -1;
    };
    Index slots;
    std::vector<slot> values;
    int64_t first_free = -1;
    size_t entry_capacity = 0;

    record_hash() = default;
    record_hash(const record_hash& other)
        : slots(other.slots), values(other.values), first_free(other.first_free),
          entry_capacity(slots.iteration_limit() ? std::max<size_t>(4, slots.iteration_limit()) : 0) {}
    record_hash(record_hash&& other) noexcept
        : slots(std::move(other.slots)), values(std::move(other.values)),
          first_free(std::exchange(other.first_free, -1)), entry_capacity(std::exchange(other.entry_capacity, 0)) {}
    record_hash& operator=(record_hash other) noexcept {
        std::swap(slots, other.slots);
        values.swap(other.values);
        std::swap(first_free, other.first_free);
        std::swap(entry_capacity, other.entry_capacity);
        return *this;
    }

    ~record_hash() {
        // The native hash destroys live entries in iteration order, even after a value slot was reused.
        if (values.empty()) return;
        int64_t position = 0, index = 0;
        const auto limit = slots.iteration_limit();
        while (slots.iteration_next(position, limit, index)) values[index].entry.reset();
    }

#ifdef SCPP_LLVM_MT_SEGMENTS
    const void* mt_value(int64_t index) const {
        const Entry& entry = *values[index].entry;
        if constexpr (std::is_same_v<Entry, record>) return &entry;
        else return &entry.value;
    }
#endif

    static record& address(Entry& entry) {
        if constexpr (std::is_same_v<Entry, record>) return entry;
        else return entry.value;
    }

    static record read(const Entry& entry) {
        if constexpr (std::is_same_v<Entry, record>) return entry;
        else return std::make_shared<fields>(*entry.value);
    }

    void grow_entries(size_t required) {
        if (required <= entry_capacity) return;
        const auto capacity = std::max(required, entry_capacity ? entry_capacity * 2 : size_t{4});
        values.reserve(capacity);
        if constexpr (std::is_same_v<Entry, embedded_record>) {
            int64_t pos = 0, index = 0;
            const auto limit = slots.iteration_limit();
            while (slots.iteration_next(pos, limit, index)) {
                auto& item = values[index].entry->value;
                if (item->observable_teardown) item = move_record_members(*item);
            }
        }
        entry_capacity = capacity;
    }

    void reserve(int64_t count) {
        slots.reserve(count);
        if (count > slots.size()) grow_entries(slots.iteration_limit() + static_cast<size_t>(count - slots.size()));
    }

    template<class Construct, class Publish> void insert(Construct construct, Publish publish) {
        // Physical hash positions govern iteration. Value slots may be reused
        // immediately, even while a reader is advancing over deletion holes.
        grow_entries(static_cast<size_t>(slots.iteration_limit()) + 1);
        bool grow = first_free < 0;
        auto index = grow ? static_cast<int64_t>(values.size()) : first_free;
        if (grow) values.emplace_back();
        try {
            construct(values[index].entry);
            publish(index);
        } catch (...) {
            values[index].entry.reset();
            if (grow) values.pop_back();
            throw;
        }
        if (!grow) first_free = values[index].next_free;
    }

    void set(const Key& key, const record& item) {
        if (!slots.has(key)) {
            insert([&](auto& entry) { entry.emplace(item); }, [&](int64_t index) { slots.set(key, index); });
        } else {
            auto& target = address(*values[slots.at(key)].entry);
            if constexpr (std::is_same_v<Entry, record>) target = item;
            else scpp_llvm_store_inline_record(&target, &item);
        }
    }

    void insert_literal(const Key& key, const record& item) {
        if (slots.has(key)) throw std::invalid_argument("duplicate_initializer_key");
        if constexpr (std::is_same_v<Entry, embedded_record>) {
            insert([&](auto& entry) { entry.emplace(move_record_members(*item)); },
                   [&](int64_t index) { slots.set(key, index); });
        } else {
            set(key, item);
        }
    }

    int64_t next_append_key() const {
        int64_t position = 0, key = 0, maximum = -1;
        const auto limit = slots.iteration_limit();
        while (slots.iteration_next_key(position, limit, key)) maximum = std::max(maximum, key);
        if (maximum == INT64_MAX) throw std::overflow_error("hash_append_key_overflow");
        return maximum + 1;
    }

    void append(const record& item) {
        set(next_append_key(), item);
    }

    bool remove(const Key& key) {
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
static void append_inline_argument(record_vector* values, embedded_record argument) {
    if (values->size() == values->capacity()) {
        auto next = scpp::detail::vector_growth(values->capacity(), values->size() + 1, sizeof(embedded_record));
        llvm_vector_capacity(*values, next, false);
    }
    llvm_vector_relocate(*values, argument);
}
extern "C" void scpp_llvm_push_vector_inline_record(record_vector* values, const record* item) {
    append_inline_argument(values, embedded_record(*item));
}
extern "C" void scpp_llvm_push_take_vector_inline_record(record_vector* values, record* item) {
    append_inline_argument(values, embedded_record(std::move(*item)));
}
extern "C" void scpp_llvm_set_vector_inline_record(record_vector* values, const int64_t* index, const record* item) {
    auto& slot = (*values)[scpp::detail::vector_index(*index, values->size())];
    scpp_llvm_store_inline_record(&slot.value, item);
}
static void set_inline_argument(record_vector* values, int64_t index, embedded_record argument) {
    auto& slot = (*values)[scpp::detail::vector_index(index, values->size())];
    move_assign_record(*slot.value, *argument.value);
}
extern "C" void scpp_llvm_set_copy_arg_vector_inline_record(record_vector* values, const int64_t* index, const record* item) {
    if ((*item)->observable_teardown) set_inline_argument(values, *index, embedded_record(*item));
    else scpp_llvm_set_vector_inline_record(values, index, item);
}
extern "C" void scpp_llvm_set_take_arg_vector_inline_record(record_vector* values, const int64_t* index, record* item) {
    set_inline_argument(values, *index, embedded_record(std::move(*item)));
}

extern "C" void* scpp_llvm_iteration_slot_vector_inline_record(record_vector* source, const int64_t* index) {
    return &(*source)[scpp::detail::vector_index(*index, source->size())].value;
}
extern "C" void* scpp_llvm_get_vector_inline_record(llvm_string_frame* frame, const record_vector* values, const int64_t* index) {
    return scpp_llvm_copy_inline_record(frame, &(*values)[scpp::detail::vector_index(*index, values->size())].value);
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
    if (slot != value) record_vector(*value).swap(*slot);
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
// Key storage retains the instance; views of that instance share its identity.
namespace {
struct shared_key_index : shared_key_table<int64_t> {
    int64_t size() const { return static_cast<int64_t>(shared_key_table<int64_t>::size()); }
    bool has(const record& key) const { return find(key) != nullptr; }
    int64_t at(const record& key) const {
        if (const auto* value = find(key)) return *value;
        throw std::out_of_range("hash_missing_key");
    }
    void reserve(int64_t count) {
        if (count < 0 || uint64_t(count) > UINT32_MAX / 2) throw std::length_error("hash_reserve_size_limit");
        if (count) reserve_entries(static_cast<size_t>(count));
    }
    int64_t iteration_limit() const { return static_cast<int64_t>(physical_size()); }
    bool iteration_next(int64_t& pos, int64_t limit, int64_t& value) const {
        const auto* entry = iteration_select(pos, limit);
        if (!entry) return false;
        ++pos;
        value = entry->value;
        return true;
    }
    bool iteration_next_key(int64_t& pos, int64_t limit, record& key) const {
        const auto* entry = iteration_select(pos, limit);
        if (!entry) return false;
        ++pos;
        key = entry->key;
        return true;
    }
    int64_t iteration_current_value(int64_t pos) const {
        if (pos <= 0 || uint64_t(pos) > physical_size() || !live[pos - 1]) throw std::out_of_range("iteration_bounds");
        return at_slot(pos - 1).value;
    }
};
template<class T> bool llvm_hash_value_present(const T&) { return true; }
bool llvm_hash_value_present(const record& value) { return bool(value); }
}

SCPP_LLVM_VALUE_HASH(hash_bool_t_shared_key, shared_key_table<bool>)
SCPP_LLVM_VALUE_HASH(hash_int32_shared_key, shared_key_table<int32_t>)
SCPP_LLVM_VALUE_HASH(hash_uint32_shared_key, shared_key_table<uint32_t>)
SCPP_LLVM_VALUE_HASH(hash_int64_shared_key, shared_key_table<int64_t>)

SCPP_LLVM_VALUE_HASH(hash_string_shared_key, shared_key_table<scpp::string>)

SCPP_LLVM_VALUE_HASH(hash_vector_bool_t_shared_key, shared_key_table<scpp::vector_bool_t>)
SCPP_LLVM_VALUE_HASH(hash_vector_float64_shared_key, shared_key_table<scpp::vector_float64>)
SCPP_LLVM_VALUE_HASH(hash_vector_string_shared_key, shared_key_table<scpp::vector_string>)
SCPP_LLVM_VALUE_HASH(hash_vector_int64_shared_key, shared_key_table<scpp::vector_int64>)
SCPP_LLVM_VALUE_HASH(hash_class_record_shared_key, shared_key_table<record>)

extern "C" void* scpp_llvm_get_or_null_hash_class_record_shared_key(llvm_string_frame* frame, const shared_key_table<record>* table, const record* key) {
    auto* entry = table->find(*key);
    return frame->own(entry ? *entry : record{});
}

// Instantiate the same C ABI for each published application value/key combination.
#define RECORD_HASH(kind, key_name, key_type, index_type, entry_type) \
    using hash_##kind##_##key_name = record_hash<key_type, index_type, entry_type>; \
    SCPP_RECORD_HASH_ABI(hash_##kind##_##key_name, key_type)
#include "llvm_record_hash_abi.hpp"
RECORD_HASH(inline_record, string, scpp::string, scpp::hash_int64_string, embedded_record)
RECORD_HASH(class_record, string, scpp::string, scpp::hash_int64_string, record)
RECORD_HASH(inline_record, int64, int64_t, scpp::hash_int64_int64, embedded_record)
RECORD_HASH(class_record, int64, int64_t, scpp::hash_int64_int64, record)
RECORD_HASH(inline_record, shared_key, record, shared_key_index, embedded_record)
RECORD_HASH(inline_record, uint32, uint32_t, scpp::hash_int64_uint32, embedded_record)
RECORD_HASH(class_record, uint32, uint32_t, scpp::hash_int64_uint32, record)

// Nested values keep the same native element representation at every boundary.
using hash_vector_class_record_string = scpp::detail::hash_table<scpp::string, class_vector, string_policy>;
SCPP_LLVM_VALUE_HASH(hash_vector_class_record_string, hash_vector_class_record_string)

using vector_vector_inline_record = std::vector<record_vector>;
using vector_hash_inline_record_string = std::vector<hash_inline_record_string>;
using hash_vector_inline_record_int64 = scpp::detail::hash_table<int64_t, record_vector, integer_policy>;
using hash_hash_inline_record_string_int64 = scpp::detail::hash_table<int64_t, hash_inline_record_string, integer_policy>;
using hash_vector_hash_inline_record_string_string = scpp::detail::hash_table<scpp::string, vector_hash_inline_record_string, string_policy>;
using hash_hash_hash_inline_record_string_int64_string = scpp::detail::hash_table<scpp::string, hash_hash_inline_record_string_int64, string_policy>;

SCPP_LLVM_VALUE_VECTOR(vector_vector_inline_record, record_vector)
SCPP_LLVM_VALUE_VECTOR(vector_vector_vector_inline_record, vector_vector_inline_record)
SCPP_LLVM_VALUE_VECTOR(vector_hash_inline_record_string, hash_inline_record_string)
SCPP_LLVM_VALUE_VECTOR(vector_hash_vector_inline_record_int64, hash_vector_inline_record_int64)
SCPP_LLVM_VALUE_HASH(hash_vector_inline_record_int64, hash_vector_inline_record_int64)
SCPP_LLVM_VALUE_HASH(hash_hash_inline_record_string_int64, hash_hash_inline_record_string_int64)
SCPP_LLVM_VALUE_HASH(hash_vector_hash_inline_record_string_string, hash_vector_hash_inline_record_string_string)
SCPP_LLVM_VALUE_HASH(hash_hash_hash_inline_record_string_int64_string, hash_hash_hash_inline_record_string_int64_string)
SCPP_LLVM_APPEND_INT_HASH(hash_vector_inline_record_int64, hash_vector_inline_record_int64)
SCPP_LLVM_APPEND_INT_HASH(hash_hash_inline_record_string_int64, hash_hash_inline_record_string_int64)

// Generated set accepts a value and forwards it into the table's by-value parameter.
template<class H, class K> static void set_inline_argument(H* value, const K* key, embedded_record argument) {
    auto forwarded = move_record_members(*argument.value);
    if (value->slots.has(*key)) {
        auto& existing = value->values[value->slots.at(*key)].entry->value;
        move_assign_record(*existing, *forwarded);
    } else {
        value->insert([&](auto& entry) { entry.emplace(move_record_members(*forwarded)); },
                      [&](int64_t index) { value->slots.set(*key, index); });
    }
}
#define INLINE_HASH_SET_ARGS(H, K) \
extern "C" void scpp_llvm_set_copy_arg_##H(H* value, const K* key, const record* item) { \
    if ((*item)->observable_teardown) set_inline_argument(value, key, embedded_record(*item)); else value->set(*key, *item); \
} \
extern "C" void scpp_llvm_set_take_arg_##H(H* value, const K* key, record* item) { \
    if ((*item)->observable_teardown) set_inline_argument(value, key, embedded_record(std::move(*item))); else value->set(*key, *item); \
}
INLINE_HASH_SET_ARGS(hash_inline_record_shared_key, record)
INLINE_HASH_SET_ARGS(hash_inline_record_uint32, uint32_t)
INLINE_HASH_SET_ARGS(hash_inline_record_int64, int64_t)
INLINE_HASH_SET_ARGS(hash_inline_record_string, scpp::string)
#undef INLINE_HASH_SET_ARGS
#ifdef SCPP_LLVM_MT_SEGMENTS
namespace {
struct vector_segment_source {
    record_vector& values;
    int64_t size() const { return static_cast<int64_t>(values.size()); }
    embedded_record* mt_data() const { return values.data(); }
};
}
extern "C" void* scpp_llvm_segment_record_slot(embedded_record* entry) { return &entry->value; }
extern "C" void scpp_llvm_grant_read_vector_inline_record(std::vector<scpp::mt::segment>* grants, void* src, int64_t offset, int64_t length) {
    grants->push_back(scpp::mt::job::borrow_read(vector_segment_source{*static_cast<record_vector*>(src)}, offset, length));
}
extern "C" void scpp_llvm_grant_write_vector_inline_record(std::vector<scpp::mt::segment>* grants, void* src, int64_t offset, int64_t length) {
    vector_segment_source view{*static_cast<record_vector*>(src)};
    grants->push_back(scpp::mt::job::borrow(view, offset, length));
}
#define LLVM_RECORD_GRANT(mode, read_only, name) \
    extern "C" void scpp_llvm_grant_##mode##_##name(std::vector<scpp::mt::segment>* grants, void* src, int64_t offset, int64_t length) { \
        grants->push_back(scpp::mt::job::borrow_mapped_hash(*static_cast<name*>(src), offset, length, read_only)); \
    }
LLVM_RECORD_GRANT(read, true, hash_inline_record_uint32)
LLVM_RECORD_GRANT(write, false, hash_inline_record_uint32)
LLVM_RECORD_GRANT(read, true, hash_inline_record_int64)
LLVM_RECORD_GRANT(write, false, hash_inline_record_int64)
LLVM_RECORD_GRANT(read, true, hash_inline_record_string)
LLVM_RECORD_GRANT(write, false, hash_inline_record_string)
#undef LLVM_RECORD_GRANT
#endif
#undef RECORD_HASH
#undef SCPP_RECORD_HASH_ABI

// Source append forwards through the concrete wrapper, table append and keyed setter.
static void append_inline_hash_argument(hash_inline_record_int64* value, embedded_record argument) {
    auto table_argument = move_record_members(*argument.value);
    const auto key = value->next_append_key();
    auto set_argument = move_record_members(*table_argument);
    value->insert([&](auto& entry) { entry.emplace(move_record_members(*set_argument)); },
                  [&](int64_t index) { value->slots.set(key, index); });
}
extern "C" void scpp_llvm_push_hash_inline_record_int64(hash_inline_record_int64* value, const record* item) {
    if ((*item)->observable_teardown) append_inline_hash_argument(value, embedded_record(*item));
    else value->append(*item);
}
extern "C" void scpp_llvm_push_take_hash_inline_record_int64(hash_inline_record_int64* value, record* item) {
    if ((*item)->observable_teardown) append_inline_hash_argument(value, embedded_record(std::move(*item)));
    else value->append(*item);
}
extern "C" void scpp_llvm_push_hash_class_record_int64(hash_class_record_int64* value, const record* item) { value->append(*item); }
extern "C" void* scpp_llvm_get_or_null_hash_class_record_string(llvm_string_frame* frame, const hash_class_record_string* value, const scpp::string* key) {
    auto found = scpp_llvm_lookup_hash_class_record_string(frame, value, key);
    return found ? found : frame->own(record{});
}
extern "C" void* scpp_llvm_get_or_null_hash_class_record_int64(llvm_string_frame* frame, const hash_class_record_int64* value, const int64_t* key) {
    auto found = scpp_llvm_lookup_hash_class_record_int64(frame, value, key);
    return found ? found : frame->own(record{});
}
extern "C" void* scpp_llvm_get_or_null_hash_class_record_uint32(llvm_string_frame* frame, const hash_class_record_uint32* value, const uint32_t* key) {
    auto found = scpp_llvm_lookup_hash_class_record_uint32(frame, value, key);
    return found ? found : frame->own(record{});
}
extern "C" void* scpp_llvm_isset_hash_class_record_string(llvm_string_frame* frame, const hash_class_record_string* value, const scpp::string* key) {
    return frame->own(value->slots.has(*key) && bool(*value->values[value->slots.at(*key)].entry));
}
extern "C" void* scpp_llvm_isset_hash_class_record_int64(llvm_string_frame* frame, const hash_class_record_int64* value, const int64_t* key) {
    return frame->own(value->slots.has(*key) && bool(*value->values[value->slots.at(*key)].entry));
}
extern "C" void* scpp_llvm_isset_hash_class_record_uint32(llvm_string_frame* frame, const hash_class_record_uint32* value, const uint32_t* key) {
    return frame->own(value->slots.has(*key) && bool(*value->values[value->slots.at(*key)].entry));
}

// A successful result owns a stable record slot. A pending member operation pins
// that slot while a subsequent operand can assign a different result to its local.
struct decoded_record_result {
    std::shared_ptr<record> slot;
    scpp::exception error;
    bool by_value;
    decoded_record_result copy() const {
        if (!slot) return *this;
        auto value = by_value ? std::make_shared<fields>(**slot) : *slot;
        return {std::make_shared<record>(std::move(value)), error, by_value};
    }
};
extern "C" void* scpp_llvm_record_result(llvm_string_frame* frame, void* value, const scpp::exception* error, int by_value) {
    std::shared_ptr<record> slot;
    if (!error->has_error()) slot = std::make_shared<record>(std::move(*static_cast<record*>(value)));
    return frame->own(decoded_record_result{std::move(slot), *error, bool(by_value)});
}
extern "C" void* scpp_llvm_copy_record_result(llvm_string_frame* frame, const decoded_record_result* result) {
    return frame->own(result->copy());
}
extern "C" void scpp_llvm_store_record_result(decoded_record_result* target, const decoded_record_result* value) {
    *target = value->copy();
}
extern "C" void* scpp_llvm_take_record_result(llvm_string_frame* frame, decoded_record_result* value) {
    return frame->own(std::move(*value));
}
extern "C" void* scpp_llvm_call_result_record_result(llvm_string_frame* frame, decoded_record_result* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame local;
    return scpp_llvm_copy_record_result(frame, body(&local, args));
}
extern "C" void* scpp_llvm_present_record_result(llvm_string_frame* frame, const decoded_record_result* result) {
    return frame->own(bool(result->slot));
}
extern "C" void* scpp_llvm_borrow_record_result(llvm_string_frame* frame, const decoded_record_result* result) {
    if (!result->slot) throw std::runtime_error("carrier_no_value");
    frame->own(result->slot);
    return result->slot.get();
}
extern "C" void* scpp_llvm_extract_record_result(llvm_string_frame* frame, const decoded_record_result* result) {
    if (!result->slot) throw std::runtime_error("carrier_no_value");
    return result->by_value ? scpp_llvm_copy_inline_record(frame, result->slot.get()) : scpp_llvm_copy_class_record(frame, result->slot.get());
}
extern "C" void* scpp_llvm_has_payload_record_result(llvm_string_frame* frame, const decoded_record_result* result) {
    return scpp_llvm_present_record_result(frame, result);
}
extern "C" void* scpp_llvm_error_record_result(llvm_string_frame* frame, const decoded_record_result* result, const bool* ok) {
    if (!*ok && !result->error.has_error()) throw std::runtime_error("result_no_error");
    return frame->own(*ok ? scpp::exception{} : result->error);
}
extern "C" void* scpp_llvm_forward_record_result(llvm_string_frame* frame, const scpp::exception* error) {
    if (!error->has_error()) throw std::invalid_argument("result_requires_real_error");
    return frame->own(decoded_record_result{{}, *error, false});
}
extern "C" void* scpp_llvm_wrap_record_result(llvm_string_frame* frame, const record* input, int by_value) {
    auto value = by_value ? std::make_shared<fields>(**input) : *input;
    return frame->own(decoded_record_result{std::make_shared<record>(std::move(value)), {}, bool(by_value)});
}

extern "C" void* scpp_llvm_take_slot_inline_record(llvm_string_frame* frame) { return llvm_take_slot<record>::create(frame); }
extern "C" void* scpp_llvm_take_slot_class_record(llvm_string_frame* frame) { return llvm_take_slot<record>::create(frame); }
extern "C" void scpp_llvm_take_emplace_record_result(llvm_take_output* slot, const decoded_record_result* result) {
    if (!result->slot) throw std::runtime_error("carrier_no_value");
    static_cast<llvm_take_slot<record>*>(slot)->emplace(result->by_value ? std::make_shared<fields>(**result->slot) : *result->slot);
}
