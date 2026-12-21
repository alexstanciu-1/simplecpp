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
extern "C" void sdk_text_bytes(void* dst, const char* bytes, size_t count) {
    if (count >= UINT32_MAX || (count && !bytes)) scpp_ir::buffer_failure(3);
    // Acquisition is the last operation that may fail. Publish only a complete header.
    using Buffer = std::remove_reference_t<decltype(storage(std::declval<Record&>()))>;
    static_assert(std::is_nothrow_default_constructible_v<Record>);
    const auto slots = count ? static_cast<uint32_t>(count + 1) : 0u;
    auto* data = scpp_ir::buffer_allocate(Buffer::layout, slots);
    if (count) {
        std::memcpy(data, bytes, count);
        data[count] = 0;
    }
    auto& b = storage(*::new (dst) Record{});
    b.data = data;
    b.live = b.limit = slots;
}
