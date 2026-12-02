#include "carriers.hpp"

namespace trial {
#define DEFINE_CARRIER(W, A) \
void append(vector_storage& v, bytes<W, A> value) { \
    static_assert(sizeof(value) == W); \
    std::memcpy(v.fresh_slot(W), &value, W); \
    v.finish_append(); \
}
DEFINE_CARRIER(1,1)
DEFINE_CARRIER(2,2)
DEFINE_CARRIER(3,1)
DEFINE_CARRIER(4,4)
DEFINE_CARRIER(5,1)
DEFINE_CARRIER(6,2)
DEFINE_CARRIER(7,1)
DEFINE_CARRIER(8,8)
DEFINE_CARRIER(16,8)
DEFINE_CARRIER(8,1)
#undef DEFINE_CARRIER

void append(vector_storage& v, void* value) {
    ::new (v.fresh_slot(sizeof(value))) void*(value);
    v.finish_append();
}
void append(vector_storage& v, strong value) {
    ::new (v.fresh_slot(sizeof(value))) strong(std::move(value));
    v.finish_append();
}
void append(vector_storage& v, weak value) {
    ::new (v.fresh_slot(sizeof(value))) weak(std::move(value));
    v.finish_append();
}
void transfer(vector_storage& v, std::size_t index, const scpp::experiment::element_layout& layout) {
    v.check_index(index);
    auto* dst = static_cast<std::byte*>(v.fresh_slot(layout.width));
    layout.move(dst, v.slot(index, layout.width), 1);
    v.finish_append();
}
}
