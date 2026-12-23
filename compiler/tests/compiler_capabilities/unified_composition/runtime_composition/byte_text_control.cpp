#include "byte_text_control.hpp"

extern "C" int64_t fn_repeat_work(Text&,int64_t,int64_t,int64_t);
extern "C" int64_t fn_exercise(int64_t n, int64_t mode, int64_t passes) {
    Text s;
#ifdef PUBLISHED
    scpp::string ch("a");
    for (int64_t i=0; i<n; ++i) s.value.append(ch);
#else
    if (mode) s.reserve(n);
    for (int64_t i=0; i<n; ++i) s.push(97);
#endif
    return fn_repeat_work(s,n,mode,passes);
}
extern "C" int64_t fn_repeat_work(Text& s, int64_t n, int64_t mode, int64_t passes) {
    Text out;
    int64_t sum = 0;
    for (int64_t pass=0; pass<passes; ++pass) {
        if (mode == 2) {
            out.clear();
            out.append(s);
        } else if (mode == 3) {
            out = s;
        } else if (mode == 4) {
            out = s;
            out.append(out);
        } else if (mode == 5) {
#ifdef PUBLISHED
            const auto view = s.value.checked_bytes();
            for (int64_t j=0; j<n; ++j) sum += view.read(j);
#else
            for (int64_t j=0; j<n; ++j) sum += s.at(j);
#endif
        }
        auto& current = mode >= 2 && mode <= 4 ? out : s;
        sum += current.length();
        if (n) sum += current.at(current.length()-1);
    }
    return sum;
}
