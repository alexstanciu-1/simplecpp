#include <functional>

namespace scpp_ir {
inline void* require_callable(control* c, void (*fail)() = [] { throw std::bad_function_call(); }) {
    if (!c) fail();
    return static_cast<allocation*>(c)->payload;
}
}
