// Link against the emitted value_storage program. Only the next allocation
// in the selected assignment fails. All other allocations use the real runtime.
#include <scpp/carriers.hpp>
#include <new>
#include <utility>

#ifdef SCPP_TEST_CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
void fn_replace_text_slot(scpp::nullable_string&, scpp::nullable_string&);
void fn_clear_text_slot(scpp::nullable_string&);
void fn_wrap_text_slot(scpp::nullable_string&, scpp::string&);
}
#ifdef SCPP_TEST_CPP
using namespace scpp_scalar;
#endif

static bool fail_next = false;
extern "C" void* __real__Znwm(std::size_t);
extern "C" void* __wrap__Znwm(std::size_t size) {
    if (std::exchange(fail_next, false)) throw std::bad_alloc();
    return __real__Znwm(size);
}

extern "C" int __real_main(int, char**);
extern "C" int __wrap_main(int argc, char** argv) {
    {
        scpp::string first{"a long, previously held payload for the lifetime check"};
        scpp::string second{"another long string that needs independent storage"};
        scpp::nullable_string x{first}, y{second};
        auto old = std::as_const(x).pin();
        auto detached = x.value();
        detached.append(scpp::string{"!"});
        if (!(*old == first)) return 61;
        fn_replace_text_slot(x, x);
        if (&*old != &x.checked_ref()) return 62;
        for (bool wrap : {false, true}) {
            fail_next = true;
            try {
                if (wrap) fn_wrap_text_slot(x, second);
                else fn_replace_text_slot(x, y);
                return 63;
            } catch (const std::bad_alloc&) {}
            if (fail_next || &*old != &x.checked_ref()) return 64;
            if (!(x.value() == first) || !(y.value() == second)) return 65;
        }
        fn_replace_text_slot(x, y);
        if (!(x.value() == second)) return 66;
        auto pin = x.pin();
        fn_clear_text_slot(x);
        if (x.has_value()) return 67;
        fn_wrap_text_slot(x, first);
        (*pin).append(scpp::string{"!"});
        if (!(*old == first) || !(x.value() == first)) return 68;
        if (*pin == second || !(y.value() == second)) return 69;
    }
    return __real_main(argc, argv);
}
