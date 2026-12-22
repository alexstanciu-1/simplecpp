// Exercise the generated public surface, including LLVM helpers, with either provider.
#include <scpp/string.hpp>
#include <cassert>
#include <cstring>
#include <new>
#include <stdexcept>
#include <string>
#include <utility>
using scpp::string;
extern "C" void scpp_string_repeat(void*, const char*, int64_t, int64_t);
extern "C" void scpp_string_format_bool(void*, int64_t);
extern "C" void scpp_string_format_uint8(void*, int64_t);

template<class Error, class F> void rejected(F fn) {
    try { fn(); assert(false); }
    catch (const Error&) {}
}
void verify(const string& s, std::string_view expected) {
    assert(std::string_view(s.data(),s.size())==expected && s.data()[s.size()]==0);
}
template<class F> void fresh(F fn, std::string_view expected) {
    alignas(string) unsigned char storage[sizeof(string)];
    fn(storage);
    auto* value=std::launder(reinterpret_cast<string*>(storage));
    verify(*value,expected);
    value->~string();
}
int main() {
    static_assert(sizeof(string)==24 && alignof(string)==8 && string::inline_capacity==22);
    rejected<std::invalid_argument>([]{ string s(nullptr,0); });
    rejected<std::out_of_range>([]{ string s("x",-1); });
    rejected<std::length_error>([]{ string s("x",INT64_MAX); });
    for (size_t n:{0,1,21,22,23,24,128,4096}) {
        std::string bytes(n,'x');
        if (n>1) bytes[n/2]=0;
        string original(bytes.data(),n);
        assert(original.is_inline()==(n<=22));
        auto copy=original;
        string replaced("previous heap-backed destination");
        replaced=copy;
        verify(replaced,bytes);
        assert(replaced.is_inline()==(n<=22));
        original.append(original);
        verify(original,bytes+bytes);
        verify(copy,bytes);
        if (n) {
            copy.set_byte(0,255);
            assert(copy.byte_at(0)==255);
            verify(original,bytes+bytes);
        }
        rejected<std::out_of_range>([&]{ copy.byte_at(n); });
        rejected<std::out_of_range>([&]{ copy.set_byte(-1,0); });
        auto moved=std::move(original);
        assert(original.is_inline());
        verify(original,"");
        verify(moved,bytes+bytes);
        moved.clear();
        assert(moved.is_inline());
        verify(moved,"");
    }
    fresh([](void* p){scpp_string_format_bool(p,0);},"false");
    fresh([](void* p){scpp_string_format_bool(p,1);},"true");
    fresh([](void* p){scpp_string_format_uint8(p,255);},"255");
    fresh([](void* p){scpp_string_repeat(p,"a\0",2,3);},std::string_view("a\0a\0a\0",6));
}
