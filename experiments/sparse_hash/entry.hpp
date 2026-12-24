#pragma once
#include "sparse.hpp"
#include <array>
#ifdef SPARSE_PROFILE
void sparse_stamp(unsigned);
#define SPARSE_PHASE(i) sparse_stamp(i)
#else
#define SPARSE_PHASE(i) ((void)0)
#endif
namespace sparse {
static_assert(sizeof(record_field)==32 && offsetof(record_field,offset)==0 && offsetof(buffer_record_layout,fields)==56);
static_assert(offsetof(record_field,child)==8 && offsetof(Layout,copy)==16);
// Compose in declaration order. The descriptor and field array share a lifetime.
template<size_t N> struct Record {
    std::array<record_field,N> fields{};
    buffer_record_layout layout{};
    Record(const Record&)=delete;
    Record& operator=(const Record&)=delete;
    explicit Record(std::array<const Layout*,N> children) {
        size_t bytes=0, align=1;
        for(size_t i=0;i<N;++i){
            auto* c=children[i];
            if (!c || !c->width || !std::has_single_bit(c->alignment)
                || c->width% c->alignment || c->width>PTRDIFF_MAX) buffer_failure(3);
            align=std::max(align,c->alignment);
            bytes=(bytes+c->alignment-1)&~(c->alignment-1);
            if (bytes>PTRDIFF_MAX-c->width) buffer_failure(3);
            fields[i]={bytes,c,0,0};
            bytes+=c->width;
        }
        bytes=(bytes+align-1)&~(align-1);
        if (!bytes || bytes>PTRDIFF_MAX) buffer_failure(3);
        using R=buffer_record_layout;
        layout={{bytes,align,R::copy,R::move,R::destroy,R::shift,R::release},fields.data(),nullptr,N};
#ifndef SPARSE_LEGACY_PRODUCT
        // This plain product has no record-level guards or authored body.
        for(auto* c:children) if(c->move || c->destroy || c->release) return;
        layout.range.move=nullptr;
        layout.range.destroy=nullptr;
        layout.range.release=nullptr;
#endif
    }
};
// Empty binding at run time. The descriptor belongs to the enclosing declaration.
template<const auto& Product> struct Owner final : Header {
    Owner() = default;
    Owner(const Owner& src) { assign(*this,Product.layout.range,src); }
    Owner& operator=(const Owner& src) {
        assign(*this,Product.layout.range,src);
        return *this;
    }
    Owner(Owner&& src) noexcept { swap(src); }
    Owner& operator=(Owner&& src) noexcept {
        if(this!=&src) {
            Owner old;
            old.swap(*this);
            swap(src);
        }
        return *this;
    }
    ~Owner() { reset(*this,Product.layout.range); }
};
inline void construct_fields(Header& b,const Layout& l,uint64_t i,uint64_t tag,
                             const void* const* args,size_t count) {
    auto& r=buffer_record_layout::of(&l);
    if (r.members!=count) buffer_failure(1);
    construct(b,l,i,tag,[&](byte* dst){
        size_t done=0;
        try {
            for(;done<count;++done){
                auto& field=r.fields[done];
                field.copy(dst+field.offset,static_cast<const byte*>(args[done]));
            }
        } catch (...) { r.unwind(dst,done); throw; }
    });
}
// plan[destination] = source + 1, or zero. Preserve the original live tag. No references escape.
static inline void relocate(Header& b,const Layout& l,const buffer_header& plan) {
    SPARSE_PHASE(1);
    if (plan.live<b.live) buffer_failure(3);
    auto* words=reinterpret_cast<const int64_t*>(plan.data);
#ifdef SPARSE_BITMAP_PLAN
    // One zeroed block for unique-source validation and occupied destinations.
    size_t sourceWords=(size_t(b.limit)+63)/64;
    size_t targetWords=(size_t(plan.live)+63)/64;
    auto seen=std::make_unique<uint64_t[]>(sourceWords+targetWords);
    auto* targets=seen.get()+sourceWords;
#else
    auto seen=std::make_unique<byte[]>(b.limit);
#endif
#ifdef SPARSE_DENSE_PLAN
    auto dest=std::make_unique_for_overwrite<unsigned[]>(b.live);
#endif
    unsigned count=0;
    for(unsigned i=0;i<plan.live;++i) {
        uint64_t word=words[i];
        if (!word) continue;
        auto src=word-1;
#ifdef SPARSE_BITMAP_PLAN
        uint64_t bit=uint64_t{1}<<(src%64);
        if (control(b,src)>=empty || (seen[src/64]&bit)) buffer_failure(1);
        seen[src/64]|=bit;
        targets[i/64]|=uint64_t{1}<<(i%64);
#else
        if (control(b,src)>=empty || seen[src]) buffer_failure(1);
        seen[src]=1;
#endif
#ifdef SPARSE_DENSE_PLAN
        if(count>=b.live) buffer_failure(1);
        dest[count]=i;
#endif
        ++count;
    }
    if (count!=b.live) buffer_failure(1);
    SPARSE_PHASE(2);
    Header next;
    allocate(next,l,plan.live);
    SPARSE_PHASE(3);
    // From here to publication every operation is nonthrowing.
#ifdef SPARSE_BITMAP_PLAN
    for(size_t block=0;block<targetWords;++block)
    for(auto bits=targets[block];bits;bits&=bits-1) {
        auto i=unsigned(64*block+std::countr_zero(bits));
        uint64_t word=words[i];
#elif defined(SPARSE_DENSE_PLAN)
    for(unsigned j=0;j<count;++j) {
        auto i=dest[j];
        uint64_t word=words[i];
#else
    for(unsigned i=0;i<plan.live;++i) {
        uint64_t word=words[i];
        if (!word) continue;
#endif
        auto src=word-1;
        buffer_relocate(l,next.data+i*l.width,b.data+src*l.width,1);
        mark(next.ctrl,next.limit,i,b.ctrl[src]);
        ++next.live;
    }
    SPARSE_PHASE(4);
    b.swap(next);
    reset(next,l,false);
    SPARSE_PHASE(5);
}
}
#undef SPARSE_PHASE
