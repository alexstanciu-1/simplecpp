#include <string_view>

// The same leaf is visible to C++ clients and compiled into LLVM native support.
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
