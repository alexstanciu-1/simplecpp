#ifdef PRODUCTION
#include <scpp/string.hpp>
#include <string_view>
// Use the same public native calls for the previous and current runtime.
namespace sdk {
struct string {
    scpp::string value;
    explicit string(std::string_view s):value(s.data(),s.size()) {}
    string(std::string_view a,std::string_view b)
        :value(scpp::detail::join_bytes(a.data(),a.size(),b.data(),b.size())) {}
    void append_literal(const char* p,size_t n) { scpp::detail::append_literal(value,p,n); }
    void append(const string& other) { value.append(other.value); }
    size_t size() const { return value.size(); }
    std::string_view view() const { return {value.data(),size()}; }
};
}
#else
#include "string.hpp"
#endif
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
#include <array>
#include <new>
#ifdef COUNT
static size_t allocations;
void* operator new(size_t n) {
    ++allocations;
    if (auto* p=std::malloc(n ? n : 1)) return p;
    throw std::bad_alloc{};
}
void operator delete(void* p) noexcept { std::free(p); }
void operator delete(void* p,size_t) noexcept { std::free(p); }
#endif

template<class F> void measure(const char* operation,size_t n,size_t expected,F run) {
    const size_t loops=n>=4096 ? 5000 : 50000;
    size_t sum=0;
#ifdef COUNT
    allocations=0;
#endif
    const auto start=std::chrono::steady_clock::now();
    for (size_t i=0;i<loops;++i) sum+=run();
    const auto end=std::chrono::steady_clock::now();
    if (sum!=loops*expected) std::abort();
#ifdef COUNT
    double result=double(allocations)/loops;
#else
    double result=std::chrono::duration<double,std::nano>(end-start).count()/loops;
#endif
    std::printf("%s,%zu,%.3f\n",operation,n,result);
}
static size_t observe(const sdk::string& value) {
    asm volatile("" : : "r"(&value) : "memory");
    return value.size();
}
// Keep setup and teardown outside the timed region for individual lifetime operations.
static void lifetime(size_t n,const sdk::string& seed) {
    constexpr size_t batch=128, repeats=100;
    alignas(sdk::string) unsigned char slots[batch][sizeof(sdk::string)];
    std::array<sdk::string*,batch> live;
    for (auto op:{"fresh","assign","drop"}) {
        double total=0;
        for (size_t j=0;j<repeats;++j) {
            const bool fresh=std::string_view(op)=="fresh", drop=std::string_view(op)=="drop";
            if (!fresh) for (size_t i=0;i<batch;++i) live[i]=new(slots[i]) sdk::string(seed);
#ifdef COUNT
            allocations=0;
#endif
            const auto start=std::chrono::steady_clock::now();
            if (fresh) for (size_t i=0;i<batch;++i) live[i]=new(slots[i]) sdk::string(seed);
            else if (drop) for (auto* ptr:live) ptr->~string();
            else for (auto* ptr:live) *ptr=seed;
            const auto end=std::chrono::steady_clock::now();
#ifdef COUNT
            total+=allocations;
#else
            total+=std::chrono::duration<double,std::nano>(end-start).count();
#endif
            if (!drop) for (auto* ptr:live) {
                if (ptr->view()!=seed.view()) std::abort();
                ptr->~string();
            }
        }
        std::printf("%s,%zu,%.3f\n",op,n,total/(batch*repeats));
    }
}
int main() {
    for (size_t n:{0,1,21,22,23,24,128,4096}) {
        const std::string input(n,'x');
        const std::string_view bytes(input);
        const sdk::string seed(bytes);
        lifetime(n,seed);
        measure("view",n,n,[&]{return seed.view().size();});
        auto left=bytes.substr(0,n/2),right=bytes.substr(n/2);
        measure("construct",n,n,[&]{return observe(sdk::string(bytes));});
        measure("join",n,n,[&]{return observe(sdk::string(left,right));});
        measure("copy",n,n,[&]{return observe(sdk::string(seed));});
        measure("append",n,n+1,[&]{sdk::string s(bytes); s.append_literal("!",1); return observe(s);});
        measure("self",n,n*2,[&]{sdk::string s(bytes); s.append(s); return observe(s);});
        measure("scan",n,n*'x',[&]{
            size_t sum=0;
            for (auto c:seed.view()) sum+=c;
            return sum;
        });
    }
}
