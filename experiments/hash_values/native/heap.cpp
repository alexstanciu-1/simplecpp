// Count glibc usable bytes for C++ allocation blocks. Fixture lifetime encloses
// the measurement window, and all measured allocations die inside it.
#include <cstddef>
#include <cstdlib>
#include <cstdio>
#include <malloc.h>
#include <new>
namespace {
bool active;
std::size_t live, peak, acquired, calls;
void* allocate(std::size_t n,std::size_t alignment=0) {
    void* p=nullptr;
    if(alignment) { if(posix_memalign(&p,alignment,n?n:1)) throw std::bad_alloc(); }
    else if(!(p=std::malloc(n?n:1))) throw std::bad_alloc();
    if(active) {
        auto bytes=malloc_usable_size(p);
        live+=bytes; acquired+=bytes; ++calls;
        if(live>peak) peak=live;
    }
    return p;
}
void release(void* p) noexcept {
    if(p && active) {
        auto bytes=malloc_usable_size(p);
        if(bytes>live) std::abort();
        live-=bytes;
    }
    std::free(p);
}
}
void heap_start() { live=peak=acquired=calls=0; active=true; }
std::size_t heap_live() { return live; }
void heap_report(std::size_t retained) {
    active=false;
    if(live) std::abort();
    std::printf("%zu %zu %zu %zu ",retained,peak,acquired,calls);
}
void* operator new(std::size_t n){return allocate(n);}
void* operator new[](std::size_t n){return allocate(n);}
void* operator new(std::size_t n,std::align_val_t a){return allocate(n,std::size_t(a));}
void* operator new[](std::size_t n,std::align_val_t a){return allocate(n,std::size_t(a));}
void operator delete(void* p) noexcept {release(p);}
void operator delete[](void* p) noexcept {release(p);}
void operator delete(void* p,std::size_t) noexcept {release(p);}
void operator delete[](void* p,std::size_t) noexcept {release(p);}
void operator delete(void* p,std::align_val_t) noexcept {release(p);}
void operator delete[](void* p,std::align_val_t) noexcept {release(p);}
void operator delete(void* p,std::size_t,std::align_val_t) noexcept {release(p);}
void operator delete[](void* p,std::size_t,std::align_val_t) noexcept {release(p);}
