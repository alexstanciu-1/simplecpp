#include "llvm_decoding.hpp"
#include <algorithm>
#include <string>

extern "C" void* scpp_llvm_decode_fields(llvm_string_frame* frame, scpp::Decoder& decoder,
    const llvm_decode_field* fields, std::size_t count, void* (*construct)(llvm_string_frame*, void* const*)) {
    // A field remains live until construction finishes. Array destruction unwinds in
    // reverse declaration order, including when a later read or construction throws.
    auto storage = std::make_unique<llvm_string_frame[]>(count);
    std::vector<void*> values(count);
    decoder.begin_object();
    while (decoder.next_field()) {
        const auto key = decoder.field_name();
        const auto* field = std::find_if(fields, fields + count, [key](const auto& entry) {
            return key == std::string_view(entry.name, entry.length);
        });
        if (field == fields + count) decoder.reject("unknown field");
        const auto index = field - fields;
        values[index] = field->read(&storage[index], decoder);
    }
    for (std::size_t index = 0; index != count; ++index) {
        if (values[index]) continue;
        const auto& field = fields[index];
        if (!field.fallback) {
            std::string message{"missing required field: "};
            message.append(field.name, field.length);
            decoder.reject(message.c_str());
        }
        values[index] = field.fallback(&storage[index]);
    }
    return construct(frame, values.data());
}
extern "C" void* scpp_llvm_decode_sequence(llvm_string_frame* frame, scpp::Decoder& decoder, llvm_decode_value read,
    void* (*empty)(llvm_string_frame*), void (*append)(void*, const void*)) {
    void* sequence = empty(frame);
    decoder.begin_array();
    while (decoder.next_element()) {
        llvm_string_frame element;
        append(sequence, read(&element, decoder));
    }
    return sequence;
}
