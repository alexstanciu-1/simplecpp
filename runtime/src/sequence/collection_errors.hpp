// Included once by the generated runtime implementation.
#include "collection_operations.hpp"
#include <stdexcept>

namespace scpp::detail {
void collection_bounds(const char* message) { throw std::out_of_range(message); }
void collection_length(const char* message) { throw std::length_error(message); }
void collection_overflow(const char* message) { throw std::overflow_error(message); }
void collection_invalid(const char* message) { throw std::invalid_argument(message); }
}
