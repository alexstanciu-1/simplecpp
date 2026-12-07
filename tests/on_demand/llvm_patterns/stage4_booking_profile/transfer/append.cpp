#include "shared_vector_storage.hpp"
using namespace scpp::detail;

// src is the caller's independent sret temporary. The caller destroys it on both exits.
extern "C" void experiment_append_move(vector_storage* dest, unsigned char* src, const element_layout* layout) {
    auto* slot = static_cast<unsigned char*>(dest->fresh_slot(layout->width));
    layout->move(slot, src, 1);
    dest->finish_append();
}
