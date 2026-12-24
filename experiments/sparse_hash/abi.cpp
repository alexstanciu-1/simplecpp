#include "entry.hpp"
using namespace sparse;
using I=int64_t;
static Header& owner(const void* p){return *static_cast<Header*>(const_cast<void*>(p));}
static const Layout& layout(const void* p){return *static_cast<const Layout*>(p);}
extern "C" I scpp_sparse_retire(const void* l,const void* h,I release){
    if(release) reset(owner(h),layout(l));
    else clear(owner(h),layout(l));
    return 1;
}
extern "C" I scpp_sparse_erase(const void* l,const void* h,I i){erase(owner(h),layout(l),i);return 1;}
extern "C" I scpp_sparse_insert(const void* l,const void* h,I i,I tag,const void* const* fields,I n){
    construct_fields(owner(h),layout(l),i,tag,fields,n);
    return 1;
}
extern "C" I scpp_replace_member(const void* l,I index,const void* slot,const void* value){
    auto& record=buffer_record_layout::of(&layout(l));
    if(uint64_t(index)>=record.members) buffer_failure(1);
    replace_live(*record.fields[index].child,static_cast<byte*>(const_cast<void*>(slot)),value);
    return 1;
}
extern "C" I scpp_sparse_relocate(const void* l,const void* h,const void* plan){
    relocate(owner(h),layout(l),*static_cast<const buffer_header*>(plan));
    return 1;
}

namespace sparse {
extern "C" void scpp_sparse_owner_drop(const void* l,void* h) noexcept {reset(owner(h),layout(l));}
extern "C" void scpp_sparse_owner_assign(const void* l,void* h,const void* src) {assign(owner(h),layout(l),owner(src));}
extern "C" void scpp_sparse_owner_copy(const void* l,void* h,const void* src) {
    auto* p=::new(h) Header{};
    assign(*p,layout(l),owner(src));
}
extern "C" void scpp_sparse_owner_replace(const void* l,void* h,void* src) noexcept {
    if(h==src)return;
    reset(owner(h),layout(l));
    owner(h).swap(owner(src));
}
}
