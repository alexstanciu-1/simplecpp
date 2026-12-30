// The same physical range and inline operations serve both SDKs.
#include "../../compiler/05_backend/native/sequence.hpp"
#include "../../compiler/05_backend/native/compact_buffer.hpp"
using scpp_ir::sequence_layout;
using scpp_ir::buffer_header;
#include "buffer_operations.inc"
extern "C" [[noreturn]] void scpp_buffer_failure(int code) { scpp_ir::buffer_failure(code); }
extern "C" [[noreturn]] void scpp_cleanup_throw(const char* bytes, int64_t size, int64_t line, const char* file) {
    scpp_boot::raise(bytes, size, line, file);
}
