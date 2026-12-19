#ifndef SCPP_PRIVATE_GENERIC_REPLACEMENT_HPP
#define SCPP_PRIVATE_GENERIC_REPLACEMENT_HPP

namespace scpp_generic {
// Only demanded by live stores. The container supplies stride and a checked destination.
struct replacement {
    void (*assign)(void*, const void*);
};

template<class T> inline void assign(void* slot, const void* source) {
    *static_cast<T*>(slot) = T(*static_cast<const T*>(source));
}
}
#endif
