#include "sequence.hpp"
#include <scpp/carriers.hpp>

extern "C" const scpp_ir::sequence_layout g_buffer_nullable_string = scpp::detail::vector_element_layout<scpp::nullable_string>;

// Use the ordinary control block and element operations for installed clients.
extern "C" const scpp_ir::sequence_layout g_buffer_shared = scpp_ir::shared_elements;
extern "C" const scpp_ir::sequence_layout g_buffer_weak = scpp_ir::weak_elements;
