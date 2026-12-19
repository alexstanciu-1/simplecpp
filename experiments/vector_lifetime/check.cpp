#include "model.hpp"
#include <coroutine>
#include <exception>
#include <cstdio>
#include <limits>
#include <scpp/vectors.hpp>

struct alignas(128) Record {
    static inline int live{}, copies{}, fail{}, moves{}, trace[256]{}, drops{};
    int n;
    explicit Record(int x) : n(x) { ++live; }
    Record(const Record& r) : n(r.n) {
        assert(reinterpret_cast<uintptr_t>(this)%128 == 0);
        if (++copies == fail) throw 42;
        ++live;
    }
    Record(Record&& r) noexcept : n(r.n) { r.n=-1; ++live; ++moves; }
    ~Record() { assert(live>0 && drops<256); trace[drops++]=n; --live; }
};
static constexpr D record{{sizeof(Record),alignof(Record),scpp_generic::copy<Record>,
    scpp_generic::drop<Record>,nullptr},scpp_generic::relocate<Record>};
static const Base* const children[]{&record};
static const D row = vector_type(children);
static const Ops lifetime{{destroy_box,dispose_box},&row};

template<class F> void failure(int after,F f) {
    auto before = Record::live;
    Record::fail = Record::copies+after;
    try { f(); assert(false); }
    catch (int e) { assert(e==42 && Record::live==before); }
    Record::fail=0;
}
static int read(const V& v,int i) {
    return static_cast<const Record*>(at(&record,&v,i))->n;
}
static Box* producer() {
    Record x(9);
    Local a(&record), rows(&row);
    append(&record,&a.v,&x);
    for (int i=0;i<5;++i) append(&row,&rows.v,&a.v);
    failure(4,[&]{ escape(lifetime,rows.v); });
    return escape(lifetime,rows.v);
}
struct Frame {
    struct promise_type {
        Frame get_return_object() {return {std::coroutine_handle<promise_type>::from_promise(*this)};}
        std::suspend_never initial_suspend() noexcept {return {};}
        std::suspend_always final_suspend() noexcept {return {};}
        void return_void() {}
        void unhandled_exception() {std::terminate();}
    };
    std::coroutine_handle<promise_type> handle;
    ~Frame(){handle.destroy();}
};
static Frame suspend(const D* binding,const V& source) {
    Local captured(binding);
    clone(binding,captured.v,source);
    co_await std::suspend_always{};
    assert(captured.v.size==1);
}
static Frame capture() {
    Local a(&record);
    Record x(3);
    append(&record,&a.v,&x);
    return suspend(&record,a.v);
}
extern "C" void pair_or_clear(const D*,V*,const void*,const void*);
int main() {
    {
        Local a(&word);
        for (Word i=1;i<=4;++i) append(&word,&a.v,&i);
        append(&word,&a.v,at(&word,&a.v,1));
        assert(*static_cast<const Word*>(at(&word,&a.v,4))==2);
#if !defined(SKIP_STDLIB_EXCEPTIONS)
        for (Word i : {Word(-1),Word(5),std::numeric_limits<Word>::max()}) {
            try { at(&word,&a.v,i); assert(false); } catch(const std::out_of_range&) {}
            assert(!erase(&word,a.v,i));
        }
        try { reserve(&word,a.v,size_t(UINT32_MAX)+1); assert(false); }
        catch (const std::length_error&) {}
#endif
#if !defined(SKIP_NATIVE)
        auto native = scpp::vector_int64::from_list(reinterpret_cast<const Word*>(a.v.data),a.v.size);
        native.set(0,77);
        assert(native.at(0)==77 && *static_cast<const Word*>(at(&word,&a.v,0))==1);
#endif
        assert(erase(&word,a.v,4));
    }
    {
        Record x(1),y(2),z(3);
        Local a(&record), b(&record);
        {
            Local pair(&record);
            for (int fail : {1,2}) {
                failure(fail,[&]{pair_or_clear(&record,&pair.v,&x,&y);});
                assert(!pair.v.data && !pair.v.capacity && !pair.v.size);
            }
            pair_or_clear(&record,&pair.v,&x,&y);
            assert(pair.v.size==2 && read(pair.v,1)==2);
        }
        reserve(&record,a.v,3);
        for (auto* p : {&x,&y,&z}) append(&record,&a.v,p);
        auto* old = a.v.data;
        failure(1,[&]{append(&record,&a.v,old);});
        failure(3,[&]{resize(&record,a.v,9,old);});
        assert(a.v.data==old && a.v.size==3 && read(a.v,0)==1);
        append(&record,&a.v,old);
        assert(read(a.v,3)==1 && Record::moves==3);
        failure(1,[&]{append(&record,&a.v,a.v.data);});
        failure(2,[&]{resize(&record,a.v,6,a.v.data);});
        assert(a.v.size==4);
        append(&record,&b.v,&z);
        int start=Record::drops;
        failure(3,[&]{replace(&record,b.v,a.v);});
        assert(Record::trace[start]==2 && Record::trace[start+1]==1 && read(b.v,0)==3);
        replace(&record,b.v,a.v);
        replace(&record,b.v,b.v);
        assert(erase(&record,b.v,1) && read(b.v,1)==3 && b.v.size==3);
        resize(&record,b.v,10,b.v.data);
        assert(read(b.v,9)==1);
        resize(&record,b.v,1,nullptr);
        clear(&record,b.v);
        assert(!b.v.size && b.v.capacity==10);
    }
    assert(!Record::live);
    auto* box=producer();
    assert(Record::live==5 && destroyed==1 && disposed==1);
    box->retain_weak();
    box->retain_strong();
    box->release_strong();
    assert(read(*static_cast<const V*>(at(&row,&box->rows,2)),0)==9);
    box->release_strong();
    assert(!Record::live && destroyed==2 && disposed==1);
    box->release_weak();
    assert(destroyed==2 && disposed==2);
    { auto f=capture(); assert(Record::live==1); }
    assert(!Record::live);
    { auto f=capture(); f.handle.resume(); assert(f.handle.done() && !Record::live); }
    assert(!Record::live);
    std::printf("header=%zu live=%d copies=%d moves=%d drops=%d owner=%d/%d\n",
        sizeof(V),Record::live,Record::copies,Record::moves,Record::drops,destroyed,disposed);
}
