#include "hand.hpp"
namespace comparison {
I Erased::position(const void* k){return Algorithm<>{c,b,plan}.position(k);}
I Erased::remove(const void* k){return Algorithm<>{c,b,plan}.remove(k);}
void Erased::put(const void* k,const void* v){Algorithm<>{c,b,plan}.put(k,v);}
void Erased::reserve(I n){Algorithm<>{c,b,plan}.reserve(n);}
void Erased::replace(const void* k,const void* v){Algorithm<> a{c,b,plan};a.write(a.position(k),v);}
}
