#include <functional>

namespace scpp_ir {
inline void* require_callable(control* c) {
    if (!c) throw std::bad_function_call();
    return static_cast<allocation*>(c)->payload;
}
}
