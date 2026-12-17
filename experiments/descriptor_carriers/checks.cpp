#include "model.hpp"
#include "owner_support.hpp"
#include <cassert>
#include <new>
#include <utility>
#include <stdexcept>
struct alignas(64) Item {
    static inline int live;
    I n;
    explicit Item(I x):n(x){ ++live; }
    Item(const Item& v):n(v.n){ if(n<0) throw std::runtime_error("copy"); ++live; }
    Item(Item&& v) noexcept:n(v.n){ ++live; }
    ~Item(){ --live; }
};
constexpr Descriptor item{
    sizeof(Item),alignof(Item),
    [](void* to,const void* from){ new(to) Item(*static_cast<const Item*>(from)); },
    [](void* to,void* from) noexcept {
        auto* p=static_cast<Item*>(from);
        new(to) Item(std::move(*p));
        p->~Item();
    },
    [](void* p) noexcept { static_cast<Item*>(p)->~Item(); }
};
struct Slot {
    alignas(Item) unsigned char storage[sizeof(Item)];
    Tag tag=empty;
    ~Slot(){ clear(&item,storage,&tag); }
};
int main(){
    using namespace scpp_ir;
    for(Tag t:{payload,failure}) {
        try {
            Slot a,b;
            Item x(73);
            put(&item,a.storage,&a.tag,t,&x);
            assert(a.tag==t && Item::live==2);
            transfer(&item,b.storage,&b.tag,a.storage,&a.tag);
            assert(a.tag==empty && b.tag==t && Item::live==2);
            assert(reinterpret_cast<Item*>(b.storage)->n==73);
            Item bad(-1);
            put(&item,a.storage,&a.tag,payload,&bad);
            assert(false);
        } catch(const std::runtime_error&) {}
        assert(Item::live==0);
    }
    {
        Slot dst;
        Item valid(17), broken(-1);
        put(&item,dst.storage,&dst.tag,payload,&valid);
        auto replace_staged=[&](const Item& src) {
            Slot stage;
            put(&item,stage.storage,&stage.tag,payload,&src);
            clear(&item,dst.storage,&dst.tag);
            transfer(&item,dst.storage,&dst.tag,stage.storage,&stage.tag);
            assert(stage.tag==empty);
        };
        try { replace_staged(broken); assert(false); }
        catch(const std::runtime_error&) {}
        assert(dst.tag==payload && reinterpret_cast<Item*>(dst.storage)->n==17);
        replace_staged(*reinterpret_cast<Item*>(dst.storage));
        assert(dst.tag==payload && reinterpret_cast<Item*>(dst.storage)->n==17);
        clear(&item,dst.storage,&dst.tag);
        clear(&item,dst.storage,&dst.tag);
        assert(Item::live==2);
    }
    assert(Item::live==0);
    Slot failed;
    Item bad(-1);
    try { put(&item,failed.storage,&failed.tag,payload,&bad); assert(false); }
    catch(const std::runtime_error&) {}
    assert(failed.tag==empty && Item::live==1);
    auto* a=own_record<I>(11);
    auto* w=retain_weak(a);
    auto* b=lock(w);
    assert(b==a && a->count==2);
    replace(a,retain_shared(a),drop_shared);
    drop_shared(b);
    drop_shared(a);
    assert(lock(w)==nullptr);
    drop_weak(w);
    Item* first=new Item(11);
    Item* second=std::exchange(first,nullptr);
    assert(!first && second->n==11);
    delete second;
    assert(Item::live==1);
}
