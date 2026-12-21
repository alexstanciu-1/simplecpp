#include "string.hpp"
#include "boot.hpp"
#include <new>
#include <cstdlib>
#include <cassert>
extern "C" int64_t fn_Q_export_636f6e73756d6572_6578657263697365(int64_t);
static int permitted;
static bool inject;
static int live, failed_attempts;
void* operator new(size_t size) {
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
// Model a host that can afford one diagnostic conversion. Failure of the conversion
// must escape to the outer handler without another attempt to allocate text.
static sdk::string translate(const sdk::string& value) {
    try { value.read(-1); }
    catch (const scpp_boot::failure& f) { return sdk::string({f.message,f.length}); }
    std::abort();
}
int main() {
    const auto baseline=live;
    {
        sdk::string x("old"), y("replacement");
        permitted=0;
        inject=true;
        assert(x.compare(y)==-1 && y.compare(x)==1 && y.compare(y)==0);
        inject=false;
        assert(failed_attempts==0);
        auto message=translate(x);
        assert(message.view()=="text index");
        rollback([&]{translate(x);});
        assert(failed_attempts==1);
        rollback([&]{sdk::string literal("bytes");});
        rollback([&]{x=y;});
        rollback([&]{x.append(x,0,3);});
        rollback([&]{x.append(x);});
        rollback([&]{x.push('a');});
        rollback([&]{sdk::string copy(y);});
        assert(x.view()=="old" && y.view()=="replacement");
        x=y;
        assert(x.view()==y.view());
    }
    // The consumer must unwind each real acquisition and never attempt a fourth.
    for (int n=0; n<=3; ++n) {
        permitted=n;
        inject=true;
        try {
            assert(fn_Q_export_636f6e73756d6572_6578657263697365(0)==73);
            assert(n==3 && permitted==0);
        } catch (const std::bad_alloc&) {
            assert(n<3 && permitted==-1);
        }
        inject=false;
        assert(live==baseline);
    }
}
