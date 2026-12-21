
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
    Record value{};
    auto& b = storage(value);
    if (count) {
        scpp_ir::buffer_grow(b.layout, b, count + 1);
        std::memcpy(b.data, bytes, count);
        b.data[count] = 0;
        b.live = static_cast<uint32_t>(count + 1);
    }
    ::new (dst) Record(static_cast<Record&&>(value));
}
