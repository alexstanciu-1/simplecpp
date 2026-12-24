#include "../../native/exact_owner.hpp"

namespace scpp_ir::exact {
extern "C" header* scpp_owner_exact_value(const void* value, size_type bytes, size_type offset) {
    return allocate(value, bytes, offset, nullptr);
}
extern "C" header* scpp_owner_exact_construct_record(const void* value, size_type bytes, size_type offset, construct init) {
    return allocate(value, bytes, offset, init);
}
extern "C" void* scpp_owner_exact_require(header** slot, size_type offset) { return require(*slot, offset); }
extern "C" header* scpp_owner_exact_retain_shared(header* c) noexcept { return retain_shared(c); }
extern "C" header* scpp_owner_exact_retain_weak(header* c) noexcept { return retain_weak(c); }
extern "C" header* scpp_owner_exact_lock(header* c) noexcept { return lock(c); }
extern "C" header* scpp_owner_exact_take(header** slot) noexcept { return take(*slot); }
extern "C" void scpp_owner_exact_drop_shared(header** slot, size_type offset, destroy drop) noexcept {
    drop_shared(*slot, offset, drop);
}
extern "C" void scpp_owner_exact_drop_weak(header** slot) noexcept { drop_weak(*slot); }
extern "C" void scpp_owner_exact_replace_shared(header** slot, header* next, size_type offset, destroy drop) noexcept {
    replace(*slot, next, [=](header* old) noexcept { drop_shared(old, offset, drop); });
}
extern "C" void scpp_owner_exact_replace_weak(header** slot, header* next) noexcept {
    replace(*slot, next, drop_weak);
}

extern "C" void* scpp_owner_direct_value(const void* value, size_type bytes, size_type align) {
    return allocate_storage<void>(value, bytes, 0, nullptr, align);
}
extern "C" void* scpp_owner_direct_construct_record(const void* value, size_type bytes, size_type align, construct init) {
    return allocate_storage<void>(value, bytes, 0, init, align);
}
extern "C" void* scpp_owner_direct_require(void** slot) { return require(*slot); }
extern "C" void* scpp_owner_direct_take(void** slot) noexcept { return take(*slot); }
extern "C" void scpp_owner_exact_drop_unique(void** slot, size_type align, destroy drop) noexcept {
    drop_unique(take(*slot), align, drop);
}
extern "C" void scpp_owner_direct_replace_unique(void** slot, void* next, size_type align, destroy drop) noexcept {
    replace(*slot, next, [=](void* old) noexcept { drop_unique(old, align, drop); });
}
}
