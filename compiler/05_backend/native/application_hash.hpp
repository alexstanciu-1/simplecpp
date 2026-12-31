#ifndef SCPP_IR_APPLICATION_HASH_HPP
#define SCPP_IR_APPLICATION_HASH_HPP
#ifndef SCPP_IR_APPLICATION_HASH_CORE_HPP
#include "application_hash_core.hpp"
#endif
#include <scpp/vectors.hpp>
#include <scpp/carriers.hpp>
#include <scpp/hashes.hpp>

namespace scpp_ir {
using integer_owner_hash = application_hash<int64_t, strong_key, integer_identity>;
using callable_hash = application_hash<scpp::string, strong_key, string_identity>;
using string_text_table = application_hash<scpp::string, scpp::hash_string_string, string_identity>;
using optional_text_hash = application_hash<scpp::string, scpp::nullable_string, string_identity>;
using integer_optional_text_hash = application_hash<int64_t, scpp::nullable_string, integer_identity>;
// Matches the two-word lowered scalar carrier. The payload is transported as bits.
struct optional_word {
    static constexpr bool tagged_word = true;
    int64_t present, payload;
    bool has_value() const noexcept { return present != 0; }
};
static_assert(sizeof(optional_word) == 16 && alignof(optional_word) == 8);
template<class T> void publish_hash_value(T* out, const optional_word& value) noexcept {
    *out = {value.present, value.payload};
}
using optional_word_hash = application_hash<int64_t, optional_word, integer_identity>;
using string_optional_word_hash = application_hash<scpp::string, optional_word, string_identity>;
using optional_text_table = application_hash<scpp::string, optional_text_hash, string_identity>;
using string_integer_owner_table = application_hash<scpp::string, integer_owner_hash, string_identity>;
using integer_grouped_owner_table = application_hash<int64_t, string_integer_owner_table, integer_identity>;
using integer_name_owner_table = application_hash<int64_t, callable_hash, integer_identity>;
using integer_flag_table = application_hash<int64_t, scpp::hash_int64_string, integer_identity>;
using optional_owner_hash = std::optional<callable_hash>;
using string_owner_table = application_hash<scpp::string, callable_hash, string_identity>;
using identity_owner_hash = application_hash<strong_key, strong_key, owner_identity>;
using owner_hash = application_hash<strong_key, int64_t, owner_identity>;
struct sequence;
using integer_sequence_hash = application_hash<int64_t, sequence, integer_identity>;
using string_sequence_hash = application_hash<scpp::string, sequence, string_identity>;
using string_text_vector_hash = application_hash<scpp::string, scpp::vector_string, string_identity>;
using string_vector_hash = application_hash<scpp::string, scpp::vector_int64, string_identity>;
using string_keyed_hash_table = application_hash<scpp::string, scpp::hash_int64_string, string_identity>;
using integer_keyed_hash_table = application_hash<scpp::string, scpp::hash_int64_int64, string_identity>;
using string_integer_table_map = application_hash<scpp::string, integer_keyed_hash_table, string_identity>;
using string_vector_table = application_hash<scpp::string, string_vector_hash, string_identity>;
using vector_hash = application_hash<int64_t, scpp::vector_int64, integer_identity>;
using nested_hash = application_hash<int64_t, scpp::hash_int64_int64, integer_identity>;
using string_record_hash = application_hash<scpp::string, record_bytes, string_identity>;
using record_hash = application_hash<int64_t, record_bytes, integer_identity>;
}
#endif
