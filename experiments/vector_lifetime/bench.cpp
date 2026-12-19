#include "model.hpp"
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
#include <scpp/vectors.hpp>

using Text = std::string;
static constexpr D text{{sizeof(Text),alignof(Text),scpp_generic::copy<Text>,
    scpp_generic::drop<Text>,nullptr},scpp_generic::relocate<Text>};
static const Base* const text_args[]{&text};
static const D text_row=vector_type(text_args);
static const Ops lifetime{{destroy_box,dispose_box},&text_row};
static const Base* const args[]{&word};
static const D row=vector_type(args);

static inline void observe(const void* p) { asm volatile("" : : "r"(p) : "memory"); }
template<class F> void measure(int reps, Word units, Word expected, F f) {
    Word sum=0;
    auto begin=std::chrono::steady_clock::now();
    for (int i=0;i<reps;++i) {
        asm volatile("" ::: "memory");
        sum+=f();
    }
    auto end=std::chrono::steady_clock::now();
    if (sum!=expected*reps) std::abort();
    std::printf("%.4f ",std::chrono::duration<double,std::nano>(end-begin).count()/(reps*units));
}
static Word get(const V& v, Word index) {
    return *static_cast<const Word*>(at(&word,&v,index));
}
[[gnu::noinline]] static void forward(const D* d,V& result,const V& source) {
    clone(d,result,source);
}
[[gnu::noinline]] static Word native_read(const scpp::vector_int64& v) {
    return v.at(v.size()-1);
}
int main(int argc,char** argv) {
    Word seed=argc>1?std::atoi(argv[1]):3;
    constexpr int n=4096, loops=512;
    Local ints(&word), small(&word);
    reserve(&word,ints.v,n);
    for (Word i=0;i<n;++i) {
        Word x=i+seed;
        append(&word,&ints.v,&x);
        if (i<8) append(&word,&small.v,&x);
    }
    for (bool preallocate : {true,false}) {
        measure(loops,n,seed+n-1,[&]{
            Local dst(&word);
            if (preallocate) reserve(&word,dst.v,n);
            for (Word i=0;i<n;++i) {Word x=i+seed; append(&word,&dst.v,&x);}
            observe(dst.v.data);
            return get(dst.v,n-1);
        });
    }
    measure(loops,n,seed*n+Word(n)*(n-1)/2,[&]{
        Word sum=0;
        for (int i=0;i<n;++i) sum+=get(ints.v,i);
        return sum;
    });
    for (int k=0;k<3;++k) {
        measure(100000,1,seed+7,[&]{
            Local dst(&word);
            if (k==0) clone(&word,dst.v,small.v);
            if (k==1) forward(&word,dst.v,small.v);
            if (k==2) replace(&word,dst.v,small.v);
            observe(dst.v.data);
            return get(dst.v,7);
        });
    }
    Local empty(&word), rows(&row);
    constexpr int count=65536;
    reserve(&row,rows.v,count);
    for (int i=0;i<count;++i) append(&row,&rows.v,i%8?&empty.v:&small.v);
    measure(64,count,count,[&]{
        Word sum=0;
        for (int i=0;i<count;++i) sum+=static_cast<const V*>(at(&row,&rows.v,i))->size;
        return sum;
    });
    measure(8,count,count,[&]{
        Local dst(&row);
        clone(&row,dst.v,rows.v);
        observe(dst.v.data);
        return dst.v.size;
    });
    Text payload(80,'a');
    Local strings(&text), nested(&text_row);
    for (int i=0;i<8;++i) append(&text,&strings.v,&payload);
    for (int i=0;i<4;++i) append(&text_row,&nested.v,&strings.v);
    measure(10000,1,8,[&]{
        Local dst(&text);
        clone(&text,dst.v,strings.v);
        observe(dst.v.data);
        return dst.v.size;
    });
    measure(3000,1,4,[&]{
        auto* p=escape(lifetime,nested.v);
        observe(p);
        Word result=p->rows.size;
        p->retain_weak(); p->release_strong(); p->release_weak();
        return result;
    });
    auto* data=reinterpret_cast<const Word*>(ints.v.data);
    auto native=scpp::vector_int64::from_list(data,n);
    measure(100000,1,seed+n-1,[&]{return native_read(native);});
    measure(5000,1,seed+n-1,[&]{
        auto input=scpp::vector_int64::from_list(data,n);
        return native_read(input);
    });
    std::puts("");
}
