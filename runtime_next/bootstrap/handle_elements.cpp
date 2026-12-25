// Pull in the ownership ABI only when an LLVM client actually needs handle elements.
#include "../../compiler/05_backend/native/sequence.hpp"
using scpp_ir::sequence_layout;
extern "C" const sequence_layout g_buffer_shared = scpp_ir::shared_elements;
extern "C" const sequence_layout g_buffer_weak = scpp_ir::weak_elements;
