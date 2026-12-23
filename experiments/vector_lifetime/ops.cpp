#include "model.hpp"

extern "C" void append(const D* type,V* v,const void* source) {
    auto* d = binding(type,*v);
    if (v->size == v->capacity) return grow_append(d,v,source);
    auto* slot = v->data + v->size*d->stride;
    if (d->copy) d->copy(d,slot,source);
    else std::memcpy(slot,source,d->stride);
    ++v->size;
}
extern "C" const void* at(const D* type,const V* v,Word i) {
    if (uint64_t(i) >= v->size) bad_index();
    return v->data + i*binding(type,*v)->stride;
}
extern "C" void release(const D* type,V* v) noexcept {
    auto* d = binding(type,*v);
    if (d->drop) while (v->size) d->drop(d,v->data + --v->size*d->stride);
    deallocate(v->data,d->alignment);
    v->data=nullptr; v->size=0; v->capacity=0;
}
