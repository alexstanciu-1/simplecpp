#include "entry.hpp"
using namespace sparse;
using I=int64_t;
static Header& owner(const void* p){return *static_cast<Header*>(const_cast<void*>(p));}
static const Layout& layout(const void* p){return *static_cast<const Layout*>(p);}
extern "C" I scpp_sparse_capacity(const void*,const void* h){return owner(h).limit;}
extern "C" I scpp_sparse_count(const void*,const void* h){return owner(h).live;}
extern "C" I scpp_sparse_control(const void*,const void* h,I i){return control(owner(h),i);}
extern "C" I scpp_sparse_clear(const void* l,const void* h){clear(owner(h),layout(l));return 1;}
extern "C" I scpp_sparse_erase(const void* l,const void* h,I i){erase(owner(h),layout(l),i);return 1;}
extern "C" I scpp_sparse_insert(const void* l,const void* h,I i,I tag,const void* a,const void* b){
    const void* fields[]={a,b};
    construct_fields(owner(h),layout(l),i,tag,fields,2);
    return 1;
}
extern "C" I g_key_equal_word(const void*,const void*) noexcept;
extern "C" I scpp_sparse_equal(const void* l,const void* h,I i,const void* key,scpp_generic::equal_fn eq){
#if defined(SPARSE_SENTINEL_CHECK) || defined(SPARSE_SHIFT_OFFSET)
    auto& b=owner(h);
    auto slot=uint64_t(i);
#ifdef SPARSE_SENTINEL_CHECK
    // An allocated table always has a non-live sentinel at limit.
    // Invalid indices can only select that sentinel, never a cloned byte.
    if(!b.limit || b.ctrl[std::min(slot,uint64_t(b.limit))]>=empty) buffer_failure(1);
#else
    if(control(b,slot)>=empty) buffer_failure(1);
#endif
    auto stride=layout(l).width;
    auto offset=slot*stride;
#ifdef SPARSE_SHIFT_OFFSET
    if(std::has_single_bit(stride)) offset=slot<<std::countr_zero(stride);
#endif
    auto* entry=b.data+offset;
#else
    auto* entry=checked(owner(h),layout(l),i);
#endif
#ifdef SPARSE_WORD_EQUAL
    if(eq==&g_key_equal_word) return __builtin_memcmp(entry,key,sizeof(uint64_t))==0;
#endif
    return eq(entry,key);
}
extern "C" I scpp_sparse_hash(const void* l,const void* h,I i,scpp_generic::hash_fn hash){
    return hash(checked(owner(h),layout(l),i));
}
extern "C" I scpp_sparse_replace(const void* l,const void* h,I i,const void* v){
    auto* entry=checked(owner(h),layout(l),i);
    auto& f=buffer_record_layout::of(&layout(l)).fields[1];
    replace(entry+f.offset,*f.child,v);
    return 1;
}
extern "C" I scpp_sparse_relocate(const void* l,const void* h,const void* plan){
    relocate(owner(h),layout(l),*static_cast<const buffer_header*>(plan));
    return 1;
}
