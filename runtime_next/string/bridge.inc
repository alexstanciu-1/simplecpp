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
    const auto b = storage(*static_cast<const Record*>(src)).ref().view();
    return b.live ? reinterpret_cast<const char*>(b.data) : "";
}
extern "C" void sdk_text_reserve(int64_t, void*);
// Only compiler-proven static bytes may cross a growth operation.
extern "C" void sdk_text_append_literal(void* dst, const char* bytes, size_t count) {
    if (!count) return;
    auto access = storage(*static_cast<Record*>(dst)).ref();
    auto b = access.view();
    const auto old = b.live ? b.live - 1 : 0;
    if (!bytes || count >= INT64_MAX - old) scpp_ir::buffer_failure(3);
    const auto length = old + count;
    if (length >= b.limit) {
        sdk_text_reserve(static_cast<int64_t>(length), dst);
        b = access.view();
    }
    std::memcpy(b.data + old, bytes, count);
    b.data[length] = 0;
    b.live = length + 1;
    access.publish(b);
}
extern "C" void sdk_text_join(void* dst, const char* bytes, size_t left, const char* tail, size_t right) {
    if (left >= INT64_MAX || right >= INT64_MAX - left || (left && !bytes) || (right && !tail))
        scpp_ir::buffer_failure(3);
    const auto count = left + right;
    static_assert(std::is_nothrow_default_constructible_v<Record>);
    auto* record = ::new (dst) Record{};
    if (!count) return;
    auto access = storage(*record).ref();
    try {
        access.grow(count + 1);
    } catch (...) {
        record->~Record();
        throw;
    }
    auto b = access.view();
    if (left) std::memcpy(b.data, bytes, left);
    if (right) std::memcpy(b.data + left, tail, right);
    b.data[count] = 0;
    b.live = count + 1;
    access.publish(b);
}
extern "C" void sdk_text_bytes(void* dst, const char* bytes, size_t count) {
    sdk_text_join(dst, bytes, count, nullptr, 0);
}
