#include "boot.hpp"
#include "storage.hpp"
#include "compact_buffer.hpp"
using scpp_ir::sequence_layout;
using scpp_ir::buffer_header;
#include "../../compiler/05_backend/emit_llvm/native/buffer_operations.inc"

extern "C" [[noreturn]] void scpp_buffer_failure(int code) { scpp_ir::buffer_failure(code); }
extern "C" [[noreturn]] void scpp_cleanup_throw(const char* bytes, int64_t size, int64_t line, const char* file) {
    scpp_boot::raise(bytes, size, line, file);
}
