#include "entry.hpp"
#include "contexts.inc"
using namespace sparse;
using I=int64_t;
struct Snapshot {
    const scpp_generic::descriptor* d;
    alignas(8) byte data[24];
    Snapshot(const scpp_generic::descriptor* t,const void* p):d(t) {
        if(d->stride>sizeof(data)||d->alignment>8)buffer_failure(1);
        d->copy(d,data,p);
    }
    ~Snapshot(){d->drop(d,data);}
};
static bool equal(scpp_generic::equal_fn f,const void* a,const void* b){
    return f==&g_key_equal_word ? __builtin_memcmp(a,b,8)==0 : f(a,b)!=0;
}
extern "C" void hand_visit(const VisitContext* c,const void* k,const void* v,const void* slots,const void*,void* out){
    auto& h=*static_cast<const Header*>(slots);
    auto& l=*c->layoutsparse_slots;
    I count=0;
    for(uint64_t i=0;i<h.limit;){
        auto bits=masks(h.ctrl,h.limit,i,0)>>48;
        if(!bits){i+=16;continue;}
        i+=std::countr_zero(bits);
        if(i>=h.limit)break;
#ifdef HAND_OWNED
        Snapshot a(c->d1,checked(h,l,i));
        Snapshot b(c->d0,checked(h,l,i)+buffer_record_layout::of(&l).fields[1].offset);
        auto* left=a.data;
        auto* right=b.data;
#else
        auto* left=checked(h,l,i);
        auto* right=checked(h,l,i)+buffer_record_layout::of(&l).fields[1].offset;
#endif
        if(equal(c->eq1,left,k))++count;
        if(equal(c->eq0,right,v))count+=2;
        ++i;
    }
    *static_cast<I*>(out)=count;
}
