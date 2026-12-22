#include "boot.hpp"
#include "../../compiler/05_backend/emit_llvm/native/pending.inc"
#include "storage.hpp"
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
using scpp_ir::sequence_layout;
using scpp_ir::buffer_header;
#include "../../compiler/05_backend/emit_llvm/native/buffer_bytes.inc"

#define Access scpp_ir::inline_access<uint64_t>
#define INLINE_OP(op) scpp_inline64_##op
#include "../../compiler/05_backend/emit_llvm/native/inline_lifetime.inc"
#undef INLINE_OP
#undef Access

extern "C" [[noreturn]] void scpp_buffer_failure(int code) { scpp_ir::buffer_failure(code); }
extern "C" [[noreturn]] void scpp_cleanup_throw(const char* bytes, int64_t size, int64_t line, const char* file) {
    scpp_boot::raise(bytes, size, line, file);
}
