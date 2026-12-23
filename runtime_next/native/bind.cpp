#include "scpp_bind.hpp"

// Qualification fixture. No connection or borrowed storage escapes this call.
extern "C" int scpp_bind_matches(const MYSQL_BIND* binding, const char* data, size_t size) noexcept {
    return binding->buffer_length == size && size != 0 && data[size-1] == 'B';
}
