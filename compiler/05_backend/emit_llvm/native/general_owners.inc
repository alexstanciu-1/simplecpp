// Confined application records. Keep callable and cursor services independent.
using scpp_ir::control;
extern "C" void scpp_begin_construction(control** slot) noexcept { scpp_ir::begin_construction(*slot); }
extern "C" void scpp_end_construction(control** slot) noexcept { scpp_ir::end_construction(*slot); }
extern "C" control* scpp_owner_allocate(scpp_ir::allocation::destructor drop) {
    return new scpp_ir::allocation(drop);
}
extern "C" control* scpp_owner_retain_shared(control* c) noexcept { return scpp_ir::retain_shared(c); }
extern "C" control* scpp_owner_retain_weak(control* c) noexcept { return scpp_ir::retain_weak(c); }
extern "C" control* scpp_owner_lock(control* c) noexcept { return scpp_ir::lock(c); }
extern "C" void scpp_owner_drop_shared(control** slot) noexcept { scpp_ir::drop_shared(*slot); }
extern "C" void scpp_owner_drop_weak(control** slot) noexcept { scpp_ir::drop_weak(*slot); }
extern "C" void scpp_owner_replace_shared(control** slot, control* acquired) noexcept {
    scpp_ir::replace(*slot, acquired, scpp_ir::drop_shared);
}
extern "C" void scpp_owner_replace_weak(control** slot, control* acquired) noexcept {
    scpp_ir::replace(*slot, acquired, scpp_ir::drop_weak);
}
extern "C" control* scpp_owner_take(control** slot) noexcept { return scpp_ir::take(*slot); }
extern "C" void scpp_owner_drop_unique(control** slot) noexcept { scpp_ir::drop_unique(*slot); }
extern "C" void scpp_owner_replace_unique(control** slot, control* acquired) noexcept {
    scpp_ir::replace(*slot, acquired, scpp_ir::drop_unique);
}
extern "C" control* scpp_owner_value(const void* value, __SIZE_TYPE__ bytes) {
    return new scpp_ir::allocation(value, bytes);
}
extern "C" control* scpp_owner_record(const void* value, __SIZE_TYPE__ bytes, scpp_ir::allocation::payload_destructor drop) {
    return new scpp_ir::allocation(value, bytes, drop);
}
extern "C" control* scpp_owner_construct_record(const void* value, __SIZE_TYPE__ bytes,
        scpp_ir::allocation::payload_constructor construct, scpp_ir::allocation::payload_destructor drop) {
    return new scpp_ir::allocation(value, bytes, construct, drop);
}
extern "C" control* scpp_owner_dynamic_record(const scpp_ir::dynamic_descriptor* ops, const void* value,
        __SIZE_TYPE__ bytes, scpp_ir::allocation::payload_constructor construct) {
    return scpp_ir::make_dynamic(*ops, value, bytes, construct);
}
extern "C" void scpp_owner_dynamic_complete(control** slot, const scpp_ir::dynamic_descriptor* ops) noexcept {
    (*slot)->ops = &ops->life;
}
extern "C" void scpp_owner_constructed(control** slot, scpp_ir::allocation::payload_destructor drop) noexcept {
    static_cast<scpp_ir::allocation*>(*slot)->destroy_fields = drop;
}
extern "C" void* scpp_owner_require(control** slot) { return scpp_ir::require(*slot); }
extern "C" void scpp_owner_identify(control* c, const char* const* ids, const scpp_ir::method_entry* methods) noexcept { scpp_ir::identify(c, ids, methods); }
extern "C" void scpp_member_reset_shared(control** slot) noexcept { scpp_ir::drop_shared(scpp_ir::take(*slot)); }
extern "C" void scpp_member_reset_weak(control** slot) noexcept { scpp_ir::drop_weak(scpp_ir::take(*slot)); }

// A distributed optimization fragment embeds these offsets. Guard archive builds
// even on machines without the LLVM development tools needed for regeneration.
static_assert(__builtin_offsetof(control, count) == 0 && sizeof(control::count) == 4);
static_assert(__builtin_offsetof(control, weak_count) == 4 && sizeof(control::weak_count) == 4);
static_assert(__builtin_offsetof(control::lifecycle, dispose) == sizeof(void*));
static_assert(sizeof(control::lifecycle) == 2 * sizeof(void*));
#pragma GCC diagnostic push
#pragma GCC diagnostic ignored "-Winvalid-offsetof"
static_assert(__builtin_offsetof(scpp_ir::allocation, payload) == sizeof(control) + 2 * sizeof(void*));
static_assert(__builtin_offsetof(scpp_ir::allocation, methods) == sizeof(control) + 4 * sizeof(void*));
#pragma GCC diagnostic pop
static_assert(__builtin_offsetof(control, ops) == 8 && sizeof(control) == 8 + sizeof(void*));
static_assert(__builtin_offsetof(scpp_ir::method_entry, id) == 0);
static_assert(__builtin_offsetof(scpp_ir::method_entry, method) == sizeof(void*));
static_assert(sizeof(scpp_ir::method_entry) == 2 * sizeof(void*));
