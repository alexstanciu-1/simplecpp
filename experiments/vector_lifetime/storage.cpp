#include "model.hpp"

using namespace scpp::detail;
extern "C" void bad_index() { throw std::out_of_range("sequence_index_out_of_range"); }
extern "C" void deallocate(Byte* p, size_t a) noexcept { vector_deallocate(p, a); }

static void acquire(const D* d, void* dest, const void* src) {
    if (d->copy) d->copy(d, dest, src);
    else std::memcpy(dest, src, d->stride);
}
static void rollback(const D* d, Byte* data, size_t first, size_t end) noexcept {
    if (d->drop) while (end > first) d->drop(d, data + --end * d->stride);
}
static Byte* allocate(const D* d, size_t count) {
    if (count > UINT32_MAX) throw std::length_error("vector_too_large");
    return vector_allocate(count, d->stride, d->alignment);
}
// Consuming relocation replaces the native move-then-destroy pair.
static void commit(const D* d, V& v, Byte* data, size_t cap) noexcept {
    if (d->relocate) {
        for (size_t i = 0; i < v.size; ++i)
            d->relocate(d, data + i*d->stride, v.data + i*d->stride);
    } else if (v.size) std::memcpy(data, v.data, v.size*d->stride);
    vector_deallocate(v.data, d->alignment);
    v.data = data;
    v.capacity = cap;
}
void reserve(const D* type, V& v, size_t n) {
    auto* d = binding(type, v);
    if (n > v.capacity) commit(d, v, allocate(d,n), n);
}
extern "C" void grow_append(const D* d, V* v, const void* value) {
    if (v->size == UINT32_MAX) throw std::length_error("vector_too_large");
    auto n = std::min<size_t>(UINT32_MAX, vector_growth(v->capacity, size_t(v->size)+1, d->stride));
    auto* data = allocate(d,n);
    try { acquire(d, data + v->size*d->stride, value); }
    catch (...) { vector_deallocate(data,d->alignment); throw; }
    commit(d,*v,data,n);
    ++v->size;
}
void resize(const D* type, V& v, size_t n, const void* value) {
    auto* d = binding(type,v);
    if (n <= v.size) { rollback(d,v.data,n,v.size); v.size = n; return; }
    bool grow = n > v.capacity;
    auto* data = grow ? allocate(d,n) : v.data;
    size_t i = v.size;
    try {
        for (; i < n; ++i) acquire(d,data + i*d->stride,value);
    } catch (...) {
        rollback(d,data,v.size,i);
        if (grow) vector_deallocate(data,d->alignment);
        throw;
    }
    if (grow) commit(d,v,data,n);
    v.size = n;
}
void clear(const D* d, V& v) noexcept {
    rollback(binding(d,v), v.data, 0, v.size);
    v.size = 0;
}
bool erase(const D* type, V& v, Word index) noexcept {
    if (index < 0 || uint64_t(index) >= v.size) return false;
    auto* d = binding(type,v);
    auto* p = v.data + index*d->stride;
    if (d->drop) d->drop(d,p);
    --v.size;
    if (!d->relocate) std::memmove(p,p+d->stride,(v.size-index)*d->stride);
    else for (; index < v.size; ++index, p+=d->stride) d->relocate(d,p,p+d->stride);
    return true;
}
void clone(const D* type, V& dst, const V& src) {
    auto* d = binding(type,src);
    assert(!dst.data && !dst.size && !dst.capacity);
    reserve(d,dst,src.size);
    if (!d->copy) {
        if (src.size) std::memcpy(dst.data,src.data,d->stride*src.size);
        dst.size = src.size;
        return;
    }
    try {
        for (; dst.size < src.size; ++dst.size) {
            auto offset = dst.size*d->stride;
            acquire(d,dst.data+offset,src.data+offset);
        }
    } catch (...) { release(d,&dst); throw; }
}
void replace(const D* d, V& dst, const V& src) {
    if (&dst == &src) return;
    Local next(d);
    clone(d,next.v,src);
    std::swap(dst.data,next.v.data);
    std::swap(dst.size,next.v.size);
    std::swap(dst.capacity,next.v.capacity);
}
static const D* child(const Base* d) { return static_cast<const D*>(d->arguments[0]); }
D vector_type(const Base* const* args) {
    return {{sizeof(V),alignof(V),[](const Base* d,void* out,const void* from) {
        auto* v = new(out) V(child(d));
        try { clone(child(d),*v,*static_cast<const V*>(from)); }
        catch (...) { v->~V(); throw; }
    }, [](const Base* d,void* value) noexcept {
        auto* v = static_cast<V*>(value);
        release(child(d),v);
        v->~V();
    },args}, [](const Base* d,void* out,void* from) noexcept {
        auto* v = new(out) V(child(d));
        auto* src = static_cast<V*>(from);
        v->data=src->data; v->size=src->size; v->capacity=src->capacity;
        src->~V();
    }};
}
int destroyed{}, disposed{};
void destroy_box(scpp::application_control* c) noexcept {
    auto* box = static_cast<Box*>(c);
    release(static_cast<const Ops*>(c->ops)->element,&box->rows);
    ++destroyed;
}
void dispose_box(scpp::application_control* c) noexcept { ++disposed; delete static_cast<Box*>(c); }
Box* escape(const Ops& ops, const V& source) {
    auto* box = new Box(ops);
    try { clone(ops.element,box->rows,source); }
    catch (...) { box->release_strong(); throw; }
    return box;
}
