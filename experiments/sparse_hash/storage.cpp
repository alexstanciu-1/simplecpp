#include <cstdlib>
#include "sparse.hpp"
#include <cassert>
using namespace sparse;
#ifdef OBSERVE
extern "C" void OBSERVE(const void*,const void*,const void*,const Header*,uint64_t*);
uint64_t observe(const Header& b,const Layout& l,int64_t at,int64_t tag){uint64_t m=0; const void* ctx[]={nullptr,&l}; OBSERVE(ctx,&at,&tag,&b,&m);return m;}
#endif
struct alignas(64) Cell { int x; };
static int budget=-1, live=0, retired=0;
static const Layout layout{sizeof(Cell),alignof(Cell),
    [](const Layout*,byte* d,const byte* s,size_t n){
        assert(n==1); if (budget==0) throw 17; if(budget>0)--budget;
        new(d) Cell(*reinterpret_cast<const Cell*>(s));++live;
    },
    [](const Layout*,byte* d,byte* s,size_t n)noexcept{
        assert(n==1);new(d) Cell(*reinterpret_cast<Cell*>(s));++live;
    },
    [](const Layout*,byte*,size_t n)noexcept{live-=n;retired+=n;},nullptr,
    [](const Layout*,byte*,size_t n,bool)noexcept{live-=n;}};
template<class F> void fails(F f){try{f();}catch(...){return;}std::abort();}
int main(){
    Header b,c;
    Cell v{42};
    for(auto n:{0LL,14LL,-1LL,4294967296LL}) fails([&]{allocate(b,layout,n);});
    allocate(b,layout,63);
    for(auto i:{0,3,14,15,31,62}) insert(b,layout,i,i,&v);
    assert(b.live==6 && live==6 && !(uintptr_t(b.data)%64));
    for(auto i:{-1,1,63}) fails([&]{checked(b,layout,i);});
    fails([&]{insert(b,layout,0,0,&v);});
    fails([&]{insert(b,layout,2,128,&v);});
    for(unsigned start=0;start<=63;++start)for(unsigned tag=0;tag<128;++tag){
        auto m=masks(b.ctrl,63,start,tag);
#ifdef OBSERVE
        assert(observe(b,layout,start,tag)==m);
#endif
        for(unsigned j=0;j<16;++j){
            auto ctrl=b.ctrl[(start+j)%64];
            assert(((m>>j)&1)==(ctrl==tag));
            assert(((m>>(16+j))&1)==(ctrl==empty));
            assert(((m>>(32+j))&1)==(ctrl==deleted));
            assert(((m>>(48+j))&1)==(ctrl<empty));
        }
    }
    fails([&]{masks(b.ctrl,63,64,1);});
#ifdef OBSERVE
    fails([&]{observe(b,layout,-1,0);});fails([&]{observe(b,layout,64,0);});fails([&]{observe(b,layout,0,128);});
#endif
    erase(b,layout,0);
    assert(b.ctrl[64]==deleted && live==5 && retired==1);
    budget=0;
    fails([&]{insert(b,layout,0,1,&v);});
    assert(b.ctrl[64]==deleted && b.live==5);
    fails([&]{replace(checked(b,layout,3),layout,&v);});
    assert(live==5 && retired==1);
    budget=2;
    fails([&]{assign(c,layout,b);});
    assert(!c.limit && live==5 && retired==1);
    budget=-1;assign(c,layout,b);assign(c,layout,c);
    assert(c.live==5 && c.ctrl[64]==deleted && live==10);
    clear(b,layout);assert(b.limit==63 && !b.live && live==5);
    reset(b,layout);reset(c,layout);assert(!live && retired==11);
    puts("PASS sparse storage, rollback, retirement and 8192 group comparisons");
}
