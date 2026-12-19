#ifndef SCPP_PRIVATE_GENERIC_REPLACEMENT_HPP
#define SCPP_PRIVATE_GENERIC_REPLACEMENT_HPP
#include <cstdint>

namespace scpp_generic {
// A null layout argument selects the retained provider. Assignment is independent.
struct physical_layout {
    std::uint64_t stride, alignment;
};
struct replacement {
    void (*assign)(void*, const void*);
};

template<class T> inline void assign(void* slot, const void* source) {
    *static_cast<T*>(slot) = T(*static_cast<const T*>(source));
}
}
#endif
