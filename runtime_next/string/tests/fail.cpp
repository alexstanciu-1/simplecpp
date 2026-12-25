#include "string.hpp"
#include "boot.hpp"
#include <new>
#include <utility>
#include <cstdlib>
#include <cassert>
extern "C" int64_t fn_Q_export_636f6e73756d6572_6578657263697365(int64_t);
static int permitted;
static bool inject;
static int live, failed_attempts;
static size_t requested;
void* operator new(size_t size) {
    requested=size;
    if (inject && permitted-- <= 0) { ++failed_attempts; throw std::bad_alloc{}; }
    auto* p=std::malloc(size ? size : 1);
    if (!p) throw std::bad_alloc{};
    ++live;
    return p;
}
void operator delete(void* p) noexcept { if (p) --live; std::free(p); }
void operator delete(void* p,size_t) noexcept { ::operator delete(p); }
template<class F> void rollback(F operation) {
    const auto baseline=live;
    permitted=0;
    inject=true;
    try { operation(); assert(false); }
    catch (const std::bad_alloc&) {}
    inject=false;
    assert(live==baseline);
}
// A short bootstrap diagnostic must remain available when allocation fails.
static sdk::string translate(const sdk::string& value) {
    try { value.read(-1); }
    catch (const scpp_boot::failure& f) { return sdk::string({f.message,f.length}); }
    std::abort();
}
static void acquisitions(int64_t op,int64_t result,int count) {
    const auto baseline=live;
    for (int n=0; n<=count; ++n) {
        permitted=n;
        inject=true;
        try {
            assert(fn_Q_export_636f6e73756d6572_6578657263697365(op)==result);
            assert(n==count && permitted==0);
        } catch (const std::bad_alloc&) {
            assert(n<count && permitted==-1);
        }
        inject=false;
        assert(live==baseline);
    }
}
int main() {
    const auto baseline=live;
    {
        constexpr auto prefix="0123456789012345678901";
        sdk::string x(prefix);
        assert(live==baseline);
        x.push('!');
        assert(live==baseline+1 && requested==46);
        const auto* heap=x.data();
        x.truncate(3);
        sdk::string moved(std::move(x));
        assert(moved.data()==heap && moved.view()=="012" && x.size()==0);
        moved.truncate(0);
        assert(live==baseline+1 && moved.data()[0]==0);
        permitted=0;
        inject=true;
        moved.push('a');
        assert(moved.data()==heap);
        inject=false;
        moved.clear();
        assert(live==baseline);
        x=sdk::string(prefix);
        sdk::string y("replacement longer than inline");
        permitted=0;
        inject=true;
        assert(x.compare(y)==-1 && y.compare(x)==1 && y.compare(y)==0);
        auto message=translate(x);
        assert(message.view()=="text index");
        inject=false;
        assert(failed_attempts==0);
        rollback([&]{x.reserve(int64_t(UINT32_MAX)+1);});
        assert(requested==uint64_t(UINT32_MAX)+2);
        rollback([&]{x.reserve(INT64_MAX-1);});
        assert(requested==uint64_t(INT64_MAX));
        rollback([&]{y.append(y);});
        rollback([&]{sdk::string literal("more bytes than fit inline");});
        rollback([&]{x=y;});
        rollback([&]{x.append(x,0,3);});
        rollback([&]{x.append(x);});
        rollback([&]{x.append_literal("tail",4);});
        rollback([&]{sdk::string joined(x.view(),"tail");});
        assert(x.view()==prefix && x.data()[22]==0);
        rollback([&]{x.push('a');});
        rollback([&]{sdk::string copy(y);});
        assert(x.view()==prefix && y.view()=="replacement longer than inline");
        x=y;
        assert(x.view()==y.view());
    }
    assert(live==baseline);
#if defined(SCPP_STORAGE_TEST_ONLY)
    // The isolated provider has no dependency on the separate exported consumer.
#elif defined(LITERAL_WORKLOAD)
    acquisitions(0,114,0);
    acquisitions(1,110,0);
    acquisitions(2,110,0);
    acquisitions(3,107,0);
    acquisitions(4,110,0);
#else
    acquisitions(0,73,0);
#endif
}
