#include "model.hpp"
#include "owner_support.hpp"
#include "errors.hpp"
#include <memory>
#include <utility>
using namespace scpp_ir;

struct Cell { I n; };
struct Inner { I n; bool present; };
static constexpr Descriptor word{sizeof(I),alignof(I),nullptr,nullptr,nullptr};
static constexpr Descriptor inner{sizeof(Inner),alignof(Inner),nullptr,nullptr,nullptr};
static constexpr Descriptor cell{sizeof(Cell),alignof(Cell),nullptr,nullptr,nullptr};
using Text = scpp::string;
using Error = scpp::exception;
static constexpr Descriptor text{
    sizeof(Text),alignof(Text),
    [](void* p,const void* from){ new(p) Text(*static_cast<const Text*>(from)); },
    [](void* p,void* from) noexcept {
        auto* v=static_cast<Text*>(from);
        new(p) Text(std::move(*v));
        v->~Text();
    },
    [](void* p) noexcept { static_cast<Text*>(p)->~Text(); }
};
static constexpr Descriptor error{
    sizeof(Error),alignof(Error),
    [](void* p,const void* from){ new(p) Error(*static_cast<const Error*>(from)); },
    [](void* p,void* from) noexcept {
        auto* v=static_cast<Error*>(from);
        new(p) Error(std::move(*v));
        v->~Error();
    },
    [](void* p) noexcept { static_cast<Error*>(p)->~Error(); }
};
static constexpr Descriptor strong{
    sizeof(control*),alignof(control*),
    [](void* p,const void* from){ new(p) control*(retain_shared(*static_cast<control* const*>(from))); },
    nullptr, [](void* p) noexcept { drop_shared(*static_cast<control**>(p)); }
};
// Move-only payloads cannot select put. A null copy hook means trivial copy.
static constexpr Descriptor exclusive{
    sizeof(Cell*),alignof(Cell*), [](void*,const void*){ __builtin_trap(); },
    nullptr, [](void* p) noexcept { delete *static_cast<Cell**>(p); }
};

static I simple(I x, Tag input) {
    I v;
    Tag state=empty;
    if(input==payload) put(&word,&v,&state,payload,&x);
    else state=input;
    I out=state==payload?v:7;
    if(state==payload) clear(&word,&v,&state);
    return out;
}

extern "C" I fn_nullable(I x) { return simple(x,x<0?empty:payload); }
extern "C" I fn_success(I x) { return simple(x,payload); }
extern "C" I fn_fallback(I x) { return simple(x,x<0?negative:payload); }
extern "C" I fn_sentinel(I x) { return simple(x,x<0?positive:x==0?negative:payload); }
extern "C" I fn_nested(I x) {
    Inner src{x,x>=0},dst;
    Tag state=empty;
    put(&inner,&dst,&state,payload,&src);
    I out=state==payload?(dst.present?dst.n:7):9;
    clear(&inner,&dst,&state);
    return out;
}
extern "C" I fn_inline_box(I x) {
    Cell a{x},b;
    Tag live=empty;
    put(&cell,&b,&live,payload,&a);
    I out=b.n;
    clear(&cell,&b,&live);
    return out;
}
extern "C" I fn_optional_record(I x) {
    Cell a{x},b;
    Tag live=empty;
    if(x>=0) put(&cell,&b,&live,payload,&a);
    I out=live?b.n:7;
    clear(&cell,&b,&live);
    return out;
}
extern "C" I fn_text_len(I x) {
    alignas(Text) unsigned char storage[sizeof(Text)];
    Tag state=empty;
    if(x>=0) {
        Text a{"a moderately long string for testing owned carrier lifetime",59};
        put(&text,storage,&state,payload,&a);
    }
    I n=state==payload?reinterpret_cast<Text*>(storage)->size():Text{"missing",7}.size();
    clear(&text,storage,&state);
    return n;
}
extern "C" I fn_errors(I x) {
    alignas(Error) alignas(I) unsigned char storage[sizeof(Error)>sizeof(I)?sizeof(Error):sizeof(I)];
    Tag state=empty;
    if(x>=0) put(&word,storage,&state,payload,&x);
    else {
        auto e=make_error(Text{"failure",7},Text{"input/current.phs",17},27,Text{"",0});
        put(&error,storage,&state,failure,&e);
    }
    I out=state==payload?*reinterpret_cast<I*>(storage):7;
    clear(state==payload?&word:&error,storage,&state);
    return out;
}
static control* create(I x) {
    return own_record<Cell>(Cell{x});
}
static I read(control* h) { return static_cast<Cell*>(require(h))->n; }
extern "C" I fn_strong(I x) {
    auto* a=create(x);
    auto* b=retain_shared(a);
    auto n=read(b);
    drop_shared(b);
    drop_shared(a);
    return n;
}
extern "C" I fn_implicit_box(I x) { return fn_strong(x); }
extern "C" I fn_observe(I x) {
    auto* a=create(x);
    auto* w=retain_weak(a);
    auto* b=lock(w);
    auto n=read(b);
    drop_shared(b);
    drop_weak(w);
    drop_shared(a);
    return n;
}
extern "C" I fn_expire(I x) {
    auto* a=create(x);
    auto* w=retain_weak(a);
    drop_shared(a);
    auto* b=lock(w);
    I n=b?read(b):7;
    drop_shared(b);
    drop_weak(w);
    return n;
}
extern "C" I fn_exclusive(I x) {
    auto* a=new Cell{x};
    auto* b=std::exchange(a,nullptr);
    auto n=b->n;
    delete b;
    return n;
}
extern "C" I fn_consume(I x) {
    Cell* a=new Cell{x};
    Cell* b;
    Tag old=payload,live=empty;
    transfer(&exclusive,&b,&live,&a,&old);
    auto n=live?b->n:7;
    clear(&exclusive,&b,&live);
    clear(&exclusive,&a,&old);
    return n;
}
extern "C" I fn_shared_result(I x) {
    control* a=create(x);
    control* b;
    Tag live=empty;
    put(&strong,&b,&live,payload,&a);
    auto n=read(b);
    clear(&strong,&b,&live);
    drop_shared(a);
    return n;
}
