#include <type_traits>
#include <utility>

// Construct directly in caller-owned, aligned storage. Only the SDK sees these functions.
extern "C" void sdk_text_empty(void* dst) noexcept { ::new (dst) Record{}; }
extern "C" void sdk_text_copy(void* dst, const void* src) { ::new (dst) Record(*static_cast<const Record*>(src)); }
extern "C" void sdk_text_move(void* dst, void* src) noexcept {
    ::new (dst) Record(static_cast<Record&&>(*static_cast<Record*>(src)));
}
extern "C" void sdk_text_assign(void* dst, const void* src) {
    *static_cast<Record*>(dst) = *static_cast<const Record*>(src);
}
extern "C" void sdk_text_replace(void* dst, void* src) noexcept {
    *static_cast<Record*>(dst) = static_cast<Record&&>(*static_cast<Record*>(src));
}
extern "C" void sdk_text_drop(void* dst) noexcept { static_cast<Record*>(dst)->~Record(); }
extern "C" const char* sdk_text_data(const void* src) noexcept {
    const auto& b = storage(*static_cast<const Record*>(src));
    return b.live ? reinterpret_cast<const char*>(b.data) : "";
}
extern "C" void sdk_text_reserve(int64_t, void*);
// Only compiler-proven static bytes may cross a growth operation.
extern "C" void sdk_text_append_literal(void* dst, const char* bytes, size_t count) {
    if (count >= UINT32_MAX || (count && !bytes)) scpp_ir::buffer_failure(3);
    if (!count) return;
    auto& b = storage(*static_cast<Record*>(dst));
    const auto old = b.live ? b.live - 1 : 0u;
    const auto length = old + count;
    if (length >= b.limit) sdk_text_reserve(static_cast<int64_t>(length), dst);
    std::memcpy(b.data + old, bytes, count);
    b.data[length] = 0;
    b.live = static_cast<uint32_t>(length + 1);
}
extern "C" void sdk_text_join(void* dst, const char* bytes, size_t left, const char* tail, size_t right) {
    if (left >= UINT32_MAX || right >= UINT32_MAX - left || (left && !bytes) || (right && !tail))
        scpp_ir::buffer_failure(3);
    const auto count = left + right;
    // Acquisition is the last operation that may fail. Publish only a complete header.
    using Buffer = std::remove_reference_t<decltype(storage(std::declval<Record&>()))>;
    static_assert(std::is_nothrow_default_constructible_v<Record>);
    const auto slots = count ? static_cast<uint32_t>(count + 1) : 0u;
    auto* data = scpp_ir::buffer_allocate(Buffer::layout, slots);
    if (count) {
        if (left) std::memcpy(data, bytes, left);
        if (right) std::memcpy(data + left, tail, right);
        data[count] = 0;
    }
    auto& b = storage(*::new (dst) Record{});
    b.data = data;
    b.live = b.limit = slots;
}
extern "C" void sdk_text_bytes(void* dst, const char* bytes, size_t count) {
    sdk_text_join(dst, bytes, count, nullptr, 0);
}
