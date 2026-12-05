#include "llvm_encoding.hpp"
#include <scpp/string/type.hpp>

extern "C" void scpp_llvm_dump(const void* slot, llvm_encoding_visit::walk walk) {
    llvm_encoding_visit context{slot, walk};
    scpp::dump_structure(&context, llvm_encoding_visit::visit);
}
extern "C" void scpp_llvm_encode_owner(scpp::Encoder& out, const void* identity, const void* slot, llvm_encoding_visit::walk walk) {
    llvm_encoding_visit context{slot, walk};
    out.owned(identity, &context, llvm_encoding_visit::visit);
}
extern "C" void scpp_llvm_encode_record(scpp::Encoder& out, const char* text, std::size_t length, std::size_t count) { out.record({text, length}, count); }
extern "C" void scpp_llvm_encode_field(scpp::Encoder& out, const char* text, std::size_t length) { out.field({text, length}); }
extern "C" void scpp_llvm_encode_string_key(scpp::Encoder& out, const scpp::string& key) { out.field({key.data(), static_cast<std::size_t>(key.size())}); }
extern "C" void scpp_llvm_encode_sequence(scpp::Encoder& out, std::size_t count) { out.sequence(count); }
extern "C" void scpp_llvm_encode_mapping(scpp::Encoder& out, std::size_t count) { out.mapping(count); }
extern "C" void scpp_llvm_encode_null(scpp::Encoder& out) { out.write_null(); }
extern "C" void scpp_llvm_encode_end_object(scpp::Encoder& out) { out.end_object(); }
extern "C" void scpp_llvm_encode_end_array(scpp::Encoder& out) { out.end_array(); }
