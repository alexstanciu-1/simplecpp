// Separate archive member for clients using additional buffer operations.
#include "boot.hpp"
#include "storage.hpp"
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
using scpp_ir::sequence_layout;
using scpp_ir::buffer_header;
#include "../../compiler/05_backend/emit_llvm/native/buffer_headers.inc"

#define Access scpp_ir::inline_access<uint32_t>
#define INLINE_OP(op) scpp_inline32_##op
#include "../../compiler/05_backend/emit_llvm/native/inline_policy.inc"
#undef INLINE_OP
#undef Access

#define Access scpp_ir::inline_access<uint64_t>
#define INLINE_OP(op) scpp_inline64_##op
#include "../../compiler/05_backend/emit_llvm/native/inline_mutation.inc"
#undef INLINE_OP
#undef Access
