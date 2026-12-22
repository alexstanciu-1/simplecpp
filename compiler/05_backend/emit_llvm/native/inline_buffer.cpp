#include "../../native/sequence.hpp"
#include "../../native/compact_buffer.hpp"
using scpp_ir::sequence_layout;

#include "../../native/inline_buffer.hpp"
#define Access scpp_ir::inline_access<uint32_t>
#define INLINE_OP(op) scpp_inline32_##op
#include "inline_policy.inc"
#undef INLINE_OP
#undef Access
#define Access scpp_ir::inline_access<uint64_t>
#define INLINE_OP(op) scpp_inline64_##op
#include "inline_policy.inc"
#undef INLINE_OP
#undef Access
