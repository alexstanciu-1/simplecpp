#include "../../../../runtime/src/hash/hash_index.hpp"
#include "../../native/key_hash.hpp"

extern "C" int64_t g_key_hash_8(const void* p) noexcept { return scpp_ir::key_hash<uint8_t>(p); }
extern "C" int64_t g_key_hash_16(const void* p) noexcept { return scpp_ir::key_hash<uint16_t>(p); }
extern "C" int64_t g_key_hash_32(const void* p) noexcept { return scpp_ir::key_hash<uint32_t>(p); }
extern "C" int64_t g_key_hash_word(const void* p) noexcept { return scpp_ir::key_hash<uint64_t>(p); }
extern "C" int64_t g_key_hash_text(const void* p) noexcept { return scpp_ir::key_hash_text(p); }
