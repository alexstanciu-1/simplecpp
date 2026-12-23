#include <scpp/encoder.hpp>
#include <scpp/string/type.hpp>
#include "owner_support.hpp"
#include "errors.hpp"
#if defined(SCPP_SDK_BOXED)
#include <scpp/boxed.hpp>
#endif

// The SDK owns the encoder and its active-owner stack. Application visitors only
// borrow the input and the encoder during these synchronous calls.
using scpp::Encoder;
extern "C" {
void scpp_structural_dump(const void* input, Encoder::visit visit) {
    scpp::dump_structure(input, visit);
}
void scpp_structural_dump_word(std::int64_t bits, Encoder::visit visit) {
    scpp::dump_structure(&bits, visit);
}
void scpp_structural_record(Encoder& out, const char* name, std::uint64_t size) { out.record(name, size); }
void scpp_structural_field(Encoder& out, const char* name) { out.field(name); }
void scpp_structural_end_object(Encoder& out) { out.end_object(); }
void scpp_structural_sequence(Encoder& out, std::uint64_t size) { out.sequence(size); }
void scpp_structural_end_array(Encoder& out) { out.end_array(); }
void scpp_structural_mapping(Encoder& out, std::uint64_t size) { out.mapping(size); }
void scpp_structural_integer_key(Encoder& out, std::int64_t key) { out.integer_key(key); }
void scpp_structural_text_key(Encoder& out, const scpp::string& key) {
    out.field({key.data(), static_cast<std::size_t>(key.size())});
}
void scpp_structural_owner(Encoder& out, scpp_ir::control* const* slot, Encoder::visit visit) {
    out.owned(*slot ? scpp_ir::require(*slot) : nullptr, visit);
}
void scpp_structural_null(Encoder& out) { out.write_null(); }
void scpp_structural_i64(Encoder& out, std::int64_t value) { out.write(value); }
void scpp_structural_u64(Encoder& out, std::uint64_t value) { out.write_unsigned(value); }
void scpp_structural_bool(Encoder& out, std::int64_t value) { out.write(value != 0); }
void scpp_structural_f64(Encoder& out, double value) { out.write(value); }
void scpp_structural_string(Encoder& out, const scpp::string& value) { out.write(value); }
void scpp_structural_nullable_string(Encoder& out, const scpp::nullable_string& value) { out.write(value); }

#if defined(SCPP_SDK_BOXED)
void scpp_structural_mixed(scpp::mixed* out, const void* input, Encoder::visit visit) {
    *out = scpp::mixed::from_record(input, visit);
}
void scpp_structural_dynamic(scpp::dynamic* out, const void* input, Encoder::visit visit) {
    *out = scpp::dynamic::from_record(input, visit);
}
void scpp_structural_write_mixed(Encoder& out, const scpp::mixed& value) { out.write(value); }
void scpp_structural_write_dynamic(Encoder& out, const scpp::dynamic& value) { out.write(value); }
#endif

void scpp_structural_error(Encoder& out, const scpp::exception& error) {
    out.record(scpp_ir::exception_source_name(error), 3);
    out.field("message");
    out.write(error.get_message());
    out.field("file");
    out.write(error.get_file());
    out.field("line");
    out.write(error.get_line());
    out.end_object();
}
}

// Native result storage belongs to the provider. Its active leaf is borrowed
// synchronously, including the exception temporary on the failure edge.
template<class Result>
static void write_result(Encoder& out, const Result& result) {
    out.record("result", 1);
    if (result.has_value()) {
        out.field("success");
        out.write(result.checked_ref());
    } else {
        out.field("failure");
        scpp_structural_error(out, result.error());
    }
    out.end_object();
}

extern "C" {
void scpp_structural_result_int64(Encoder& out, const scpp::result_int64& value) { write_result(out, value); }
void scpp_structural_result_bool_t(Encoder& out, const scpp::result_bool_t& value) { write_result(out, value); }
void scpp_structural_result_float64(Encoder& out, const scpp::result_float64& value) { write_result(out, value); }
void scpp_structural_result_string(Encoder& out, const scpp::result_string& value) { write_result(out, value); }
#if defined(SCPP_SDK_BOXED) && (__has_include(<scpp/json/decode_mixed.hpp>) || __has_include(<scpp/curl/getinfo.hpp>))
void scpp_structural_result_mixed(Encoder& out, const scpp::result_mixed& value) { write_result(out, value); }
#endif
#if defined(SCPP_SDK_BOXED) && __has_include(<scpp/json/decode.hpp>)
void scpp_structural_result_dynamic(Encoder& out, const scpp::result_dynamic& value) { write_result(out, value); }
#endif
}

// Legacy providers copy each scalar or trivial record into caller-sized storage.
// Keep the mutable key alive across visits and release it on every exit.
using table_next = std::int64_t (*)(const void*, std::int64_t*, std::int64_t, void*, void*);
extern "C" void scpp_structural_table(Encoder& out, const void* input, std::int64_t limit,
                                      std::int64_t text_key, table_next next, void* entry, Encoder::visit visit) {
    std::int64_t position = 0;
    std::int64_t number = 0;
    scpp::string text;
    void* key = text_key ? static_cast<void*>(&text) : static_cast<void*>(&number);
    while (next(input, &position, limit, key, entry)) {
        if (text_key) scpp_structural_text_key(out, text);
        else out.integer_key(number);
        visit(entry, out);
    }
}
