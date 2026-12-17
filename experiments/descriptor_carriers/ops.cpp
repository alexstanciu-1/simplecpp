#include "model.hpp"

void put(const Descriptor* d, void* dst, Tag* state, Tag tag, const void* src) {
    if (d->copy) d->copy(dst,src);
    else std::memcpy(dst,src,d->size);
    *state=tag;
}

void transfer(const Descriptor* d, void* dst, Tag* state, void* src, Tag* old) noexcept {
    if (d->move) d->move(dst,src);
    else std::memcpy(dst,src,d->size);
    *state=*old;
    *old=empty;
}

void clear(const Descriptor* d, void* dst, Tag* state) noexcept {
    if (*state!=empty) {
        *state=empty;
        if (d->drop) d->drop(dst);
    }
}
