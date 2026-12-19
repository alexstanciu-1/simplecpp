#include "model.hpp"

extern "C" void pair_or_clear(const D* type, V* slot, const void* x, const void* y) {
    try {
        append(type,slot,x);
        append(type,slot,y);
    } catch (...) {
        release(type,slot);
        throw;
    }
}
