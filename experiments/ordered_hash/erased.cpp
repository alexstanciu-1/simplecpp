#include "map_io.hpp"
#include <bit>
#include <stdexcept>
struct ctx_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e {
    const scpp_generic::descriptor* d1;
    scpp_generic::hash_fn hash1;
    const scpp_generic::descriptor* dword;
    scpp_generic::equal_fn eq1;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* stride1;
    const scpp_generic::descriptor* strideword;
};
struct ctx_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574 {
    const scpp_generic::descriptor* d0;
    const scpp_generic::descriptor* d1;
    const scpp_generic::descriptor* dword;
    scpp_generic::hash_fn hash1;
    const scpp::detail::element_layout* layout0;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* stride0;
    const scpp_generic::descriptor* stride1;
    const scpp_generic::descriptor* strideword;
    scpp_generic::equal_fn eq1;
};
struct ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665 {
    const scpp_generic::descriptor* dword;
    const scpp::detail::element_layout* layout0;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* strideword;
};
struct ctx_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665 {
    const scpp_generic::descriptor* d1;
    const scpp_generic::descriptor* dword;
    scpp_generic::hash_fn hash1;
    const scpp::detail::element_layout* layout0;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* strideword;
    scpp_generic::equal_fn eq1;
    const scpp_generic::descriptor* stride1;
};
struct ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365 {
    const scpp_generic::descriptor* d0;
    const scpp_generic::descriptor* d1;
    scpp_generic::hash_fn hash1;
    const scpp::detail::element_layout* layout0;
    const scpp_generic::descriptor* stride0;
    const scpp::detail::element_layout* transfer0;
    const scpp_generic::descriptor* dword;
    scpp_generic::equal_fn eq1;
    const scpp::detail::element_layout* layout1;
    const scpp::detail::element_layout* layoutword;
    const scpp_generic::descriptor* stride1;
    const scpp_generic::descriptor* strideword;
};
using I=int64_t;
using U=uint64_t;
using Header=scpp_ir::buffer_header;
using Layout=scpp::detail::element_layout;
using namespace scpp_ir;
static inline const Header& read_header(const void* p){return *static_cast<const Header*>(p);}
static inline Header& edit(const void* p){return *static_cast<Header*>(const_cast<void*>(p));}
static inline I word(const void* p){I v;__builtin_memcpy(&v,p,8);return v;}
static inline I get(const Header& b,U i){if(i>=b.live)buffer_failure(1);return word(b.data+8*i);}
static inline void set(Header& b,U i,I x){if(i>=b.live)buffer_failure(1);__builtin_memcpy(b.data+i*8,&x,8);}
static inline void push(Header& b,I x){if(b.live==b.limit)buffer_failure(0);__builtin_memcpy(b.data+8ULL*b.live,&x,8);++b.live;}
struct Masks{uint32_t matches,empty;};
static inline Masks masks(const Header& b,U start,unsigned char tag){
 if(start>=(b.live>3?b.live-3:0))buffer_failure(1);
 using Bytes=unsigned char __attribute__((ext_vector_type(32)));
 using Mask=bool __attribute__((ext_vector_type(32)));
 Bytes x;__builtin_memcpy(&x,b.data+8*start,32);
 auto hits=__builtin_convertvector(x==tag,Mask);
 auto free=__builtin_convertvector(x==static_cast<unsigned char>(0),Mask);
 uint32_t lo=__builtin_bit_cast(uint32_t,hits),hi=__builtin_bit_cast(uint32_t,free);
 return {lo,hi};
}
static inline I tagof(I h){I t=(h>>48)&255;return t+(t==0);}
extern "C" void scpp_g_Q_73_Q_local_636f6c6c656374696f6e73_72756e74696d655f686173685f706f736974696f6e(const scpp_generic::descriptor* d0,const scpp_generic::descriptor* dword,scpp_generic::equal_fn eq0,const Layout* layout0,const Layout* layoutword,const scpp_generic::descriptor* stride0,const scpp_generic::descriptor* strideword,const void*p0,const void*p1,const void*p2,const void*p3,const void*p4,void*out) {
 auto& keys=read_header(p0);auto& hashes=read_header(p1);auto& buckets=read_header(p2);
 I result=-1;
 if(buckets.live){
  I h=word(p4),n=get(buckets,0),g=h&(n-1);
  for(I j=0;j<n;++j,g=(g+1)&(n-1)){
   U b=1+4*U(g);
   auto m=masks(buckets,b,tagof(h));
   for(U hits=m.matches|(U(m.empty)<<32);hits;hits&=hits-1){ if(std::countr_zero(hits)>=32){::new(out) I(-1-(g*32+std::countr_zero(hits)-32));return;}
    U i=U(get(buckets,1+4*n+g*32+std::countr_zero(hits)))-1;
    if(get(hashes,i)!=h)continue;
    if(i>=keys.live)buffer_failure(1);
    auto* candidate=keys.data+i*layout0->width;
    if(eq0 ? eq0(candidate,p3) : __builtin_memcmp(candidate,p3,8)==0){::new(out) I(i);return;}
   }

  }
 }
 ::new(out) I(result);
}
static I vacancy(const Header& b,I h){
 I n=get(b,0),g=h&(n-1);
 for(I j=0;j<n;++j,g=(g+1)&(n-1)){
  auto free=masks(b,1+4*U(g),0).empty;
  if(free)return g*32+std::countr_zero(free);
 }
 buffer_failure(0);
}
static void publish(Header& b,I bucket,I hash,I i){
 U base=1+4*(U(bucket)>>5),lane=bucket&31,w=base+lane/8,shift=8*(lane&7);
 set(b,w,(U(get(b,w))&~(255ULL<<shift))|(U(tagof(hash))<<shift));set(b,1+get(b,0)*4+bucket,i+1);
}
static void rebuild(const Layout& l,Header& b,const Header& hashes,I groups){
 buffer_truncate(l,b,0);push(b,groups);I zero=0;buffer_construct_repeated(l,b,36*groups,&zero);
 for(I i=0;i<hashes.live;i++){I h=get(hashes,i);publish(b,vacancy(b,h),h,i);}
}
extern "C" void scpp_g_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665(const ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, void* out) {
 auto dword=ctx->dword;
 auto layout0=ctx->layout0;
 auto layout1=ctx->layout1;
 auto layoutword=ctx->layoutword;
 auto strideword=ctx->strideword;

 I n=word(p0);if(n==0)return;if(n<0||n>536870912)throw std::length_error("study");
 I x=16;while(x<n)x*=2;
 buffer_grow(*layout1,edit(p1),x);buffer_grow(*layout0,edit(p2),x);buffer_grow(*layoutword,edit(p3),x);
 auto& b=edit(p4);I g=1;while(g*24<n)g*=2;
 if(1+g*36>b.live){buffer_grow(*layoutword,b,1+g*36);rebuild(*layoutword,b,read_header(p3),g);}
}
extern "C" void scpp_g_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e(const ctx_Q_74_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a706f736974696f6e* ctx, const void* p0, const void* p1, const void* p2, const void* p3, void* out) {
 auto d1=ctx->d1;
 auto hash1=ctx->hash1;
 auto dword=ctx->dword;
 auto eq1=ctx->eq1;
 auto layout1=ctx->layout1;
 auto layoutword=ctx->layoutword;
 auto stride1=ctx->stride1;
 auto strideword=ctx->strideword;

 I h=([](scpp_generic::hash_fn fn,const void* key) noexcept -> int64_t {
        if(fn) return fn(key);
        uint64_t v; __builtin_memcpy(&v,key,8);
        v^=v>>16;v*=0x85ebca6bULL;v^=v>>13;v*=0xc2b2ae35ULL;v^=v>>16;
        return v & INT64_MAX;
    })(hash1,p0),i;
 [[clang::always_inline]] scpp_g_Q_73_Q_local_636f6c6c656374696f6e73_72756e74696d655f686173685f706f736974696f6e(d1,dword,eq1,layout1,layoutword,stride1,strideword,p1,p2,p3,p0,&h,&i);
 ::new(out) I(i<0?0:i+1);
}
extern "C" void scpp_g_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574(const ctx_Q_64_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a707574* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, const void* p5, void* out) {
 auto d0=ctx->d0;
 auto d1=ctx->d1;
 auto dword=ctx->dword;
 auto hash1=ctx->hash1;
 auto layout0=ctx->layout0;
 auto layout1=ctx->layout1;
 auto layoutword=ctx->layoutword;
 auto stride0=ctx->stride0;
 auto stride1=ctx->stride1;
 auto strideword=ctx->strideword;
 auto eq1=ctx->eq1;

 I h=([](scpp_generic::hash_fn fn,const void* key) noexcept -> int64_t {
        if(fn) return fn(key);
        uint64_t v; __builtin_memcpy(&v,key,8);
        v^=v>>16;v*=0x85ebca6bULL;v^=v>>13;v*=0xc2b2ae35ULL;v^=v>>16;
        return v & INT64_MAX;
    })(hash1,p0),i;
 scpp_g_Q_73_Q_local_636f6c6c656374696f6e73_72756e74696d655f686173685f706f736974696f6e(d1,dword,eq1,layout1,layoutword,stride1,strideword,p2,p4,p5,p0,&h,&i);
 auto& keys=edit(p2);auto& vals=edit(p3);auto& hashes=edit(p4);auto& b=edit(p5);
 if(i>=0){buffer_write(*layout0,vals,i,p1);return;}
 I slot=-1-i,old=b.live;i=keys.live;
 if(i>=keys.limit||i>=vals.limit||i>=hashes.limit||(i+1)*36>(old-1)*24){
  I n=i+1;const ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665 growth{dword,layout0,layout1,layoutword,strideword};scpp_g_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72657365727665(&growth,&n,p2,p3,p4,p5,nullptr);
  if(old!=b.live)slot=vacancy(b,h);
 }
 buffer_append(*layout1,keys,p0);
 try{buffer_append(*layout0,vals,p1);}catch(...){buffer_truncate(*layout1,keys,vals.live);throw;}
 push(hashes,h);publish(b,slot,h,i);
}
extern "C" void scpp_g_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365(const ctx_Q_72_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a7265706c616365* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, const void* p5, void* out) {
 auto d0=ctx->d0;
 auto d1=ctx->d1;
 auto hash1=ctx->hash1;
 auto layout0=ctx->layout0;
 auto stride0=ctx->stride0;
 auto transfer0=ctx->transfer0;
 auto dword=ctx->dword;
 auto eq1=ctx->eq1;
 auto layout1=ctx->layout1;
 auto layoutword=ctx->layoutword;
 auto stride1=ctx->stride1;
 auto strideword=ctx->strideword;

 I h=([](scpp_generic::hash_fn fn,const void* key) noexcept -> int64_t {
        if(fn) return fn(key);
        uint64_t v; __builtin_memcpy(&v,key,8);
        v^=v>>16;v*=0x85ebca6bULL;v^=v>>13;v*=0xc2b2ae35ULL;v^=v>>16;
        return v & INT64_MAX;
    })(hash1,p0),i;
 [[clang::always_inline]] scpp_g_Q_73_Q_local_636f6c6c656374696f6e73_72756e74696d655f686173685f706f736974696f6e(d1,dword,eq1,layout1,layoutword,stride1,strideword,p2,p4,p5,p0,&h,&i);
 if(i<0)throw std::out_of_range("key");
 buffer_write(*layout0,edit(p3),i,p1,transfer0);
}
extern "C" void scpp_g_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665(const ctx_Q_70_Q_export_636f6c6c656374696f6e73_52756e74696d65486173683a3a72656d6f7665* ctx, const void* p0, const void* p1, const void* p2, const void* p3, const void* p4, void* out) {
 auto d1=ctx->d1;
 auto dword=ctx->dword;
 auto hash1=ctx->hash1;
 auto layout0=ctx->layout0;
 auto layout1=ctx->layout1;
 auto layoutword=ctx->layoutword;
 auto strideword=ctx->strideword;
 auto eq1=ctx->eq1;
 auto stride1=ctx->stride1;

 I h=([](scpp_generic::hash_fn fn,const void* key) noexcept -> int64_t {
        if(fn) return fn(key);
        uint64_t v; __builtin_memcpy(&v,key,8);
        v^=v>>16;v*=0x85ebca6bULL;v^=v>>13;v*=0xc2b2ae35ULL;v^=v>>16;
        return v & INT64_MAX;
    })(hash1,p0),i;
 scpp_g_Q_73_Q_local_636f6c6c656374696f6e73_72756e74696d655f686173685f706f736974696f6e(d1,dword,eq1,layout1,layoutword,stride1,strideword,p1,p3,p4,p0,&h,&i);
 if(i<0){::new(out) I(0);return;}
 I cached=get(read_header(p3),i);buffer_erase(*layout1,edit(p1),i);buffer_erase(*layout0,edit(p2),i);buffer_erase(*layoutword,edit(p3),i);
 auto& b=edit(p4);I n=get(b,0),g=cached&(n-1),tags=1+4*n;bool found=false;
 for(I j=0;j<n&&!found;++j,g=(g+1)&(n-1)){
  I base=1+g*4;auto m=masks(b,base,tagof(cached));
  for(uint32_t hits=m.matches;hits&&!found;hits&=hits-1){
   I lane=std::countr_zero(hits),slot=tags+32*g+lane;
   if(get(b,slot)!=i+1)continue;
   if(!m.empty){rebuild(*layoutword,b,read_header(p3),n);::new(out) I(1);return;}
   I w=base+lane/8;set(b,w,U(get(b,w))&~(255ULL<<((lane&7)*8)));set(b,slot,0);found=true;
  }
 }
 if(!found)rebuild(*layoutword,b,read_header(p3),n);
 else for(I j=tags;j<b.live;j++){I pos=get(b,j);set(b,j,pos-(U(i+1-pos)>>63));}
 ::new(out) I(1);
}
