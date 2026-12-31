#include <new>
#include <scpp/hashes.hpp>
#include "../../native/sequence.hpp"
#include "../../native/application_hash.hpp"
#include "../../native/generic_table.hpp"

// Compile opaque policies once with native support, outside the user's compilation units.
#define SCPP_GENERIC_TABLE(NAME, ...) \
    extern "C" void* scpp_table_##NAME(int64_t op, const void* table, int64_t index, \
            const void* key, const void* input, void* output) { \
        return scpp_generic::table_operation<__VA_ARGS__>(op, table, index, key, input, output); \
    }
SCPP_GENERIC_TABLE(hash_int64_int64, scpp::hash_int64_int64)
SCPP_GENERIC_TABLE(hash_int64_string, scpp::hash_int64_string)
SCPP_GENERIC_TABLE(hash_string_int64, scpp::hash_string_int64)
SCPP_GENERIC_TABLE(hash_string_string, scpp::hash_string_string)
SCPP_GENERIC_TABLE(hash_optional_word, scpp_ir::optional_word_hash, int64_t, scpp_ir::optional_word, true)
SCPP_GENERIC_TABLE(hash_string_optional_word, scpp_ir::string_optional_word_hash, scpp::string, scpp_ir::optional_word, true)
SCPP_GENERIC_TABLE(hash_vector, scpp_ir::vector_hash, int64_t, scpp::vector_int64, true)
SCPP_GENERIC_TABLE(hash_callable, scpp_ir::callable_hash, scpp::string, scpp::application_control*, true, scpp::string, scpp_ir::strong_key)
SCPP_GENERIC_TABLE(hash_integer_owner, scpp_ir::integer_owner_hash, int64_t, scpp::application_control*, true, int64_t, scpp_ir::strong_key)
SCPP_GENERIC_TABLE(hash_owner, scpp_ir::owner_hash, scpp::application_control*, int64_t, true, scpp_ir::strong_key)
#undef SCPP_GENERIC_TABLE

// Direct calls for the closed value operations seen by visible algorithms.
#define SCPP_TABLE_VALUES(NAME) \
    extern "C" void scpp_table_##NAME##_read(const scpp::NAME* table, const void* key, void* dst) { \
        scpp_generic::table_operation<scpp::NAME>(scpp_generic::read, table, 0, key, nullptr, dst); \
    } \
    extern "C" int64_t scpp_table_##NAME##_limit(const scpp::NAME* table) { return table->iteration_limit(); } \
    extern "C" int64_t scpp_table_##NAME##_snapshot(const scpp::NAME* table, int64_t* pos, int64_t limit, void* dst) { \
        int64_t ready; \
        scpp_generic::table_operation<scpp::NAME>(scpp_generic::snapshot, table, limit, pos, &ready, dst); \
        return ready; \
    }
SCPP_TABLE_VALUES(hash_int64_int64)
SCPP_TABLE_VALUES(hash_int64_string)
SCPP_TABLE_VALUES(hash_string_int64)
SCPP_TABLE_VALUES(hash_string_string)
#undef SCPP_TABLE_VALUES

// Text table lifetimes must also be available to units with only borrowed inputs.
#define SCPP_TABLE_STORAGE(NAME) \
    extern "C" void scpp_table_##NAME##_copy(void* dst, const scpp::NAME* src) { new (dst) scpp::NAME(*src); } \
    extern "C" void scpp_table_##NAME##_drop(scpp::NAME* t) noexcept { t->~NAME(); }
SCPP_TABLE_STORAGE(hash_string_int64)
SCPP_TABLE_STORAGE(hash_string_string)
#undef SCPP_TABLE_STORAGE
