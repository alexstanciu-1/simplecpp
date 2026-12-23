#include "boot.hpp"
#include "string.hpp"
#include <cassert>
#include <utility>
#include <string>
extern "C" int64_t fn_Q_export_636f6e73756d6572_6578657263697365(int64_t);
extern "C" int64_t fn_Q_export_74657874_74657374(int64_t);
extern "C" int64_t fn_Q_export_74657874_6f72646572(int64_t,int64_t);
using sdk::string;
void verify(const string& s,std::string_view bytes) {
    const auto v = s.view();
    assert(v == bytes && v.data()[v.size()] == 0);
}
template<class F> void rejected(F call) {
    try { call(); assert(false); }
    catch (const scpp_boot::failure& e) {
        assert(e.code == scpp_boot::reason::literal && e.line > 0 && e.file && e.length);
    }
}
// Scalar reference independent of libc's comparison result and of the SDK.
static void compare_pair(std::string_view a, std::string_view b) {
    size_t i = 0;
    while (i < a.size() && i < b.size() && a[i] == b[i]) ++i;
    int expected = (a.size() > b.size()) - (a.size() < b.size());
    if (i < a.size() && i < b.size())
        expected = static_cast<unsigned char>(a[i]) < static_cast<unsigned char>(b[i]) ? -1 : 1;
    const string left(a), right(b);
    assert(left.compare(right) == expected && right.compare(left) == -expected);
    assert(left.compare(left) == 0);
    verify(left,a);
    verify(right,b);
}
int main() {
    auto order = fn_Q_export_74657874_6f72646572;
    assert(order(INT64_MIN,INT64_MAX)==-1 && order(INT64_MAX,INT64_MIN)==1 && order(-5,-5)==0);
    assert(fn_Q_export_74657874_74657374(0)==97);
    rejected([]{fn_Q_export_74657874_74657374(-1);});
    rejected([]{fn_Q_export_74657874_74657374(5);});
    static_assert(sizeof(string)==24 && alignof(string)==8);
    // Never hold a borrowed address across a callback that can replace the source.
    string subject("abc");
    try { subject.append_literal("x",INT64_MAX-2); assert(false); }
    catch (const scpp_boot::failure& e) { assert(e.code==scpp_boot::reason::capacity); }
    verify(subject,"abc");
    alignas(string) unsigned char raw[sizeof(string)];
    try { sdk_text_join(raw,"x",INT64_MAX-1,"y",1); assert(false); }
    catch (const scpp_boot::failure& e) { assert(e.code==scpp_boot::reason::capacity); }
    auto visit = [&](auto callback) {
        const string snapshot(subject);
        for (auto byte : snapshot.view()) callback(byte);
    };
    std::string seen;
    visit([&](char c) { subject=string("replacement"); seen+=c; });
    assert(seen=="abc");
    const std::string long_subject(128,'z');
    subject=string(long_subject);
    seen.clear();
    visit([&](char c) { subject.clear(); seen+=c; });
    assert(seen==long_subject);
    verify(subject,"");
    auto exercise = fn_Q_export_636f6e73756d6572_6578657263697365;
    assert(exercise(0)==73 && exercise(2)==8 && exercise(4)==105);
    rejected([&]{exercise(8);});
    for (size_t n: {0,1,15,16,21,22,23,24,31,255,4096}) {
        std::string bytes(n,'x');
        if (n>1) bytes[n/2]=0;
        compare_pair(bytes,bytes);
        compare_pair(bytes,bytes + '\0');
        for (auto i : {size_t(0),n/2,n ? n-1 : 0}) {
            if (i == n) continue;
            auto left = bytes, right = bytes;
            left[i] = 127;
            right[i] = char(128);
            compare_pair(left,right);
            left[i] = 0;
            right[i] = char(255);
            compare_pair(left,right);
        }
        string s(bytes);
        verify(s,bytes);
        const std::string tail("\0\xff!",3);
        string joined(s.view(),tail);
        verify(joined,bytes+tail);
        string appended(bytes);
        appended.append_literal("\0\xff!",3);
        verify(appended,bytes+tail);
        appended.reserve(n+8);
        const auto* reserved=appended.data();
        appended.append_literal("\0\xff!",3);
        assert(appended.data()==reserved);
        verify(appended,bytes+tail+tail);
        auto copy=s;
        s.append(s,0,n);
        verify(s,bytes+bytes);
        verify(copy,bytes);
        if (n>1) {
            s.append(s,1,n-1);
            verify(s,bytes+bytes+bytes.substr(1));
            copy.write(0,255);
            assert(copy.read(0)==255 && s.read(0)=='x' && copy.compare(s)>0);
        }
        auto moved=std::move(s);
        verify(s,"");
        s=moved;
        assert(s.compare(moved)==0);
        s=s;
        s=std::move(s);
        s.truncate(n);
        verify(s,bytes);
        rejected([&]{s.read(n);});
        rejected([&]{s.write(-1,42);});
        rejected([&]{s.append(s,0,n+1);});
        rejected([&]{s.reserve(-1);});
        rejected([&]{s.reserve(INT64_MAX);});
        verify(s,bytes);
        s.reserve(8192);
        s.push(0);
        s.append(s,0,n+1);
        verify(s,(bytes+'\0')+(bytes+'\0'));
        s.clear();
        verify(s,"");
        s=std::move(moved);
        verify(moved,"");
    }
}
