#include "entry.hpp"
using namespace scpp::sdk_detail;
using I=scpp::int64;
#define NI __attribute__((noinline))
#include "calls.inc"

// The caller passes a runtime context. No concrete host binding is visible.
extern "C" void candidate_dispatch(const ProbeContext* ctx,const void* key,
                                   const void* slots,void* out){
    bool direct=ctx->PROBE_EQUAL==&g_key_equal_word;
#ifdef SPARSE_PAIR
    direct=direct && ctx->PROBE_HASH==&g_key_hash_word;
#endif
    if(direct){
        auto bound=*ctx;
        bound.PROBE_EQUAL=&g_key_equal_word;
#ifdef SPARSE_PAIR
        bound.PROBE_HASH=&g_key_hash_word;
#endif
#ifdef SPARSE_INLINE_SITE
        [[clang::always_inline]]
#endif
        PROBE_CALL(&bound,key,slots,out);
    }else{
#ifdef SPARSE_OUTLINE_FALLBACK
        [[clang::noinline]]
#endif
        PROBE_CALL(ctx,key,slots,out);
    }
}
