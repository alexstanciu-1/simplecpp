#include "hash_index.hpp"
#include <scpp/string.hpp>
#include <string_view>

// Both emitters use these nonthrowing key observations without a native table.
// Integer and identity policies hash exactly the bits compared by their peer.
namespace scpp_ir {
template<class Word> inline int64_t key_hash(const void* address) noexcept {
    Word bits;
    __builtin_memcpy(&bits, address, sizeof(bits));
    return scpp::detail::hash_detail::mix64(bits) & INT64_MAX;
}
inline int64_t key_hash_text(const void* address) noexcept {
    const auto& text = *static_cast<const scpp::string*>(address);
    std::string_view bytes(text.data(), text.size());
    return scpp::detail::hash_detail::mix64(std::hash<std::string_view>{}(bytes)) & INT64_MAX;
}
}

extern "C" int64_t g_key_hash_8(const void* p) noexcept { return scpp_ir::key_hash<uint8_t>(p); }
extern "C" int64_t g_key_hash_16(const void* p) noexcept { return scpp_ir::key_hash<uint16_t>(p); }
extern "C" int64_t g_key_hash_32(const void* p) noexcept { return scpp_ir::key_hash<uint32_t>(p); }
extern "C" int64_t g_key_hash_word(const void* p) noexcept { return scpp_ir::key_hash<uint64_t>(p); }
extern "C" int64_t g_key_hash_text(const void* p) noexcept { return scpp_ir::key_hash_text(p); }

extern "C" int64_t g_key_equal_word(const void* a, const void* b) noexcept {
    return __builtin_memcmp(a, b, sizeof(uint64_t)) == 0;
}
