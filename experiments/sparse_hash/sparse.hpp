#pragma once
#include "map_io.hpp"
#include "inline_buffer.hpp"
#include "buffer_record.hpp"
#include <bit>
#include <memory>
#include <utility>
namespace sparse {
using namespace scpp_ir;
using byte = unsigned char;
using Layout = sequence_layout;
constexpr byte empty = 128, deleted = 254, sentinel = 255;
constexpr unsigned width = 16;
struct Header {
    byte* data = nullptr;
    byte* ctrl = nullptr;
    unsigned live = 0, limit = 0;
    Header() = default;
    Header(const Header&) = delete;
    Header& operator=(const Header&) = delete;
    void swap(Header& b) noexcept {
        std::swap(data,b.data); std::swap(ctrl,b.ctrl);
        std::swap(live,b.live); std::swap(limit,b.limit);
    }
};
static_assert(sizeof(Header)==24 && offsetof(Header,data)==0 && offsetof(Header,live)==16 && offsetof(Header,ctrl)==8 && offsetof(Header,limit)==20);
inline void init_controls(byte* c,unsigned n) noexcept {
    std::memset(c,empty,size_t(n)+width);
    c[n]=sentinel;
}
inline void allocate(Header& b,const Layout& l,uint64_t n) {
    if (b.limit || n<width-1 || n>UINT32_MAX || n>PTRDIFF_MAX/l.width) buffer_failure(3);
    auto c=std::make_unique_for_overwrite<byte[]>(n+width);
    auto* p=buffer_allocate(l,n);
    init_controls(c.get(),n);
    b.ctrl=c.release(); b.data=p; b.limit=n;
}
inline void mark(byte* c,unsigned n,unsigned i,byte tag) noexcept {
    c[i]=tag;
    if (i<width-1) c[size_t(n)+1+i]=tag;
}
inline byte control(const Header& b,uint64_t i) {
    if (i>=b.limit) buffer_failure(1);
    return b.ctrl[i];
}
inline byte* checked(const Header& b,const Layout& l,uint64_t i) {
    if (control(b,i)>=empty) buffer_failure(1);
    return b.data+i*l.width;
}
template<class Acquire> void construct(Header& b,const Layout& l,uint64_t i,uint64_t tag,Acquire acquire) {
    if (tag>=empty || control(b,i)<empty) buffer_failure(1);
    acquire(b.data+i*l.width);
    mark(b.ctrl,b.limit,i,tag);
    ++b.live;
}
inline void insert(Header& b,const Layout& l,uint64_t i,uint64_t tag,const void* source) {
    construct(b,l,i,tag,[&](byte* p){
        if (l.copy) l.copy(&l,p,static_cast<const byte*>(source),1);
        else std::memcpy(p,source,l.width);
    });
}
inline void replace(byte* p,const Layout& l,const void* source) {
    replace_live(l,p,source);
}
// The caller has proved liveness. Withdraw the slot before running user cleanup.
inline void retire_at(Header& b,const Layout& l,unsigned i,byte marker,bool retire) noexcept {
    mark(b.ctrl,b.limit,i,marker);
    --b.live;
    auto* p=b.data+i*l.width;
    if (!retire) l.discard(p,1);
    else if (l.destroy) l.destroy(&l,p,1);
}
inline void erase(Header& b,const Layout& l,uint64_t i,bool vacancy=false) {
    if(control(b,i)>=empty)buffer_failure(1);
    retire_at(b,l,i,vacancy?empty:deleted,true);
}
inline void clear(Header& b,const Layout& l,bool retire=true) noexcept {
    if (!b.limit) return;
    if (l.destroy || l.release) {
        for (auto i=b.limit;i && b.live;) {
            if (b.ctrl[--i]>=empty) continue;
            retire_at(b,l,i,empty,retire);
        }
    }
    b.live=0;
    init_controls(b.ctrl,b.limit);
}
inline void reset(Header& b,const Layout& l,bool retire=true) noexcept {
    Header old;
    b.swap(old);
    clear(old,l,retire);
    buffer_free(l,old.data); delete[] old.ctrl;
}
inline void assign(Header& b,const Layout& l,const Header& src) {
    if (&b==&src) return;
    Header next;
    if (src.limit) {
        allocate(next,l,src.limit);
        try {
            for (unsigned i=0;i<src.limit;++i) {
                auto tag=src.ctrl[i];
                if (tag<empty) insert(next,l,i,tag,src.data+i*l.width);
                else if (tag==deleted) mark(next.ctrl,next.limit,i,deleted);
            }
        } catch (...) {reset(next,l,false);throw;}
    }
    b.swap(next);
    reset(next,l);
}
// Four independent 16-bit masks. All bits, including bit 63, are data.
inline uint64_t masks(const byte* c,uint64_t limit,uint64_t at,uint64_t tag) {
    if (at>limit || !limit || tag>=empty) buffer_failure(1);
    using Bytes=byte __attribute__((ext_vector_type(16)));
    using Bits=bool __attribute__((ext_vector_type(16)));
    Bytes x;
    __builtin_memcpy(&x,c+at,width);
    auto mask=[](auto v){return uint64_t(__builtin_bit_cast(uint16_t,__builtin_convertvector(v,Bits)));};
    return mask(x==byte(tag)) | (mask(x==empty)<<16) | (mask(x==deleted)<<32) | (mask(x<empty)<<48);
}
}
