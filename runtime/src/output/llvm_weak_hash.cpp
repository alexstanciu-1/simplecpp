#include "string_frame.hpp"
#include "llvm_collection_field.hpp"
#include "llvm_value_hash_abi.hpp"
#include "llvm_shared_key.hpp"

namespace {
using observer = std::weak_ptr<fields>;
using text_table = scpp::detail::hash_table<scpp::string, observer, string_policy>;
using signed_table = scpp::detail::hash_table<int64_t, observer, integer_policy>;
using unsigned_table = scpp::detail::hash_table<uint32_t, observer, integer_policy>;

// An entry holds an observer even after the observed allocation expires.
bool llvm_hash_value_present(const observer&) { return true; }
}

SCPP_LLVM_VALUE_HASH(hash_weak_record_string, text_table)
SCPP_LLVM_VALUE_HASH(hash_weak_record_int64, signed_table)
SCPP_LLVM_VALUE_HASH(hash_weak_record_uint32, unsigned_table)
SCPP_LLVM_VALUE_HASH(hash_weak_record_shared_key, shared_key_table<observer>)
SCPP_LLVM_APPEND_INT_HASH(hash_weak_record_int64, signed_table)
