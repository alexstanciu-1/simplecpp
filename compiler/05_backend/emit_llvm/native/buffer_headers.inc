#include "../../native/buffer_range.hpp"
// Instantiate the same C boundary for both physical policies.
#define Header scpp_ir::buffer_header
#define BUFFER_NAME(op) scpp_buffer_##op
#include "buffer_policy.inc"
#undef BUFFER_NAME
#undef Header
#define Header scpp_ir::wide_buffer_header
#define BUFFER_NAME(op) scpp_buffer64_##op
#include "buffer_policy.inc"
#undef BUFFER_NAME
#undef Header
