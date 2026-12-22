#include <scpp/string.hpp>
#ifdef TEST_VIEWS
#include <boot.hpp>
#endif
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
#include <new>
#ifdef COUNT
static size_t allocs, bytes;
#if defined(DELIVERY) || defined(COUNT_TRANSFERS)
// Only the counter executable wraps the SDK entry points. These counters
// describe calls crossing the SDK boundary, including inline string values.
static size_t copies, assignments, moves, replacements;
extern "C" {
void __real_sdk_text_copy(void*, const void*);
void __real_sdk_text_assign(void*, const void*);
void __real_sdk_text_move(void*, void*) noexcept;
void __real_sdk_text_replace(void*, void*) noexcept;
void __wrap_sdk_text_copy(void* dst, const void* src) { ++copies; __real_sdk_text_copy(dst, src); }
void __wrap_sdk_text_assign(void* dst, const void* src) { ++assignments; __real_sdk_text_assign(dst, src); }
void __wrap_sdk_text_move(void* dst, void* src) noexcept { ++moves; __real_sdk_text_move(dst, src); }
void __wrap_sdk_text_replace(void* dst, void* src) noexcept { ++replacements; __real_sdk_text_replace(dst, src); }
}
#endif
void* operator new(size_t n) {
    ++allocs;
    bytes+=n;
    if (auto p=std::malloc(n?n:1)) return p;
    throw std::bad_alloc{};
}
void operator delete(void* p) noexcept { std::free(p); }
void operator delete(void* p,size_t) noexcept { std::free(p); }
#endif
#ifdef TEST_UNWIND
#include <scpp/str/string_byte_slice.hpp>
#endif
#ifdef LLVM
#include <scpp/str/string_byte_slice.hpp>
extern "C" void scpp_runtime_function_call_string_string_int_int_736370703a3a7374723a3a737472696e675f627974655f736c696365(
    void* out,const scpp::string* s,int64_t start,int64_t n) {
    new(out) scpp::string(scpp::str::string_byte_slice(*s,start,n));
}
extern "C" int64_t fn_workload(int64_t,const scpp::string&);
#define RUN fn_workload
#elif defined(AUTHORED)
namespace scpp_scalar { int64_t fn_workload(int64_t,const scpp::string&); }
#define RUN scpp_scalar::fn_workload
#else
long long workload(int,const scpp::string&);
#define RUN workload
#endif

static void run(int kind,const std::string& text) {
    const scpp::string s(text.data(),text.size());
    const auto value=RUN(kind,s);
#ifdef COUNT
    allocs=bytes=0;
#if defined(DELIVERY) || defined(COUNT_TRANSFERS)
    copies=assignments=moves=replacements=0;
#endif
    if (RUN(kind,s)!=value) std::abort();
#if defined(DELIVERY) || defined(COUNT_TRANSFERS)
    std::printf("%d,%zu,%lld,%zu,%zu,%zu,%zu,%zu,%zu\n",kind,text.size(),(long long)value,
                allocs,bytes,copies,assignments,moves,replacements);
#else
    std::printf("%d,%zu,%lld,%zu,%zu\n",kind,text.size(),(long long)value,allocs,bytes);
#endif
#else
    using clock=std::chrono::steady_clock;
    unsigned reps=1;
    for (;;) {
        uint64_t sum=0;
        auto start=clock::now();
        for(unsigned i=0;i<reps;++i) sum+=uint64_t(RUN(kind,s));
        double ns=std::chrono::duration<double,std::nano>(clock::now()-start).count();
        if(sum!=uint64_t(value)*reps) std::abort();
        if(ns>=2000000 || reps>=2000000 || std::getenv("CHECK_ONLY")) {
            std::printf("%d,%zu,%lld,%.3f\n",kind,text.size(),(long long)value,ns/reps);
            break;
        }
        reps*=8;
    }
#endif
}

#ifdef TEST_FIELDS
#include "inspect.inc"
#endif
int main() {
#ifdef TEST_FIELDS
    check_fields();
#endif
#ifdef TEST_UNWIND
    std::string source(41, 'z');
    source += ",more";
    const scpp::string input(source.data(), source.size());
    for (int i=0;i<100;++i) {
#ifdef TEST_VIEWS
        for (int kind=10;kind<=18;++kind) {
            if (kind==14) continue;
            try { RUN(kind,input); std::abort(); }
            catch (const scpp_boot::failure&) {}
        }
        if (RUN(19,scpp::string("x\0\xff\0",4))!=1) std::abort();
        if (RUN(14,scpp::string("\0\xff",2))!=255 || RUN(14,scpp::string())!=0) std::abort();
#else
        try { RUN(8,input); std::abort(); }
        catch (const scpp::str::injected_failure&) {}
#endif
        if (RUN(1,input)!=1) std::abort();
    }
#endif
#ifdef DELIVERY
    for(int k:{2,4,8}) {
        auto run = [](int kind,const std::string& text) {
            for(int offset:{0,10,20}) ::run(kind+offset,text);
        };
#else
    for(int k=1;k<=9;++k) {
#endif
#ifndef AUTHORED
        if(k>7) break;
#endif
#ifdef FIELDS_ONLY
        if (k!=1 && k!=2 && k!=4) continue;
#ifdef INSTALLED_FIELDS
        if (k==1) continue;
#endif
#endif
        if(k==5) {
            for(auto s:{"0","123456789","9223372036854775807"}) run(k,s);
        } else if(k==4) {
            std::string row="a,\"b,c\",\"d\"\"e\",,f";
            run(k,row);
#ifdef FIELDS_ONLY
            for (int n : {4000,4096,4200}) run(k,std::string(n, 'x'));
            run(k,std::string(255, ','));
            run(k,"\"" + std::string(2048, ',') + "\"");
#endif
            auto copy=row;
            for(int i=1;i<128;++i) row+=","+copy;
            run(k,row);
        } else {
            for(auto n:{0,16,22,23,256,4096}) {
                std::string text(n,'a');
                for(int i=0;i<n;++i) text[i]=i%32==31?',':char('a'+i%23);
                run(k,text);
            }
#ifdef FIELDS_ONLY
            for (int n : {4000,4095,4200}) run(k,std::string(n,'x'));
            run(k,std::string(255,','));
#endif
            run(k,std::string(",a,,b,\0c,",9));
        }
    }
}
