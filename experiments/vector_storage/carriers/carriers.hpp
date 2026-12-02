#pragma once

#include "../vector_storage.hpp"
#include <cstdint>
#include <memory>

namespace trial {
using scpp::experiment::vector_storage;

// The compiler would emit only the distinct (width, alignment) pairs in use.
// Native benchmark calls cross a real translation-unit boundary, without LTO.
template<std::size_t Width, std::size_t Alignment>
struct alignas(Alignment) bytes { unsigned char data[Width]; };

#define DECLARE_CARRIER(W, A) void append(vector_storage&, bytes<W, A>);
DECLARE_CARRIER(1,1)
DECLARE_CARRIER(2,2)
DECLARE_CARRIER(3,1)
DECLARE_CARRIER(4,4)
DECLARE_CARRIER(5,1)
DECLARE_CARRIER(6,2)
DECLARE_CARRIER(7,1)
DECLARE_CARRIER(8,8)
DECLARE_CARRIER(16,8)
DECLARE_CARRIER(8,1)
#undef DECLARE_CARRIER

using strong = std::shared_ptr<void>;
using weak = std::weak_ptr<void>;
void append(vector_storage&, void*);
void append(vector_storage&, strong);
void append(vector_storage&, weak);
// The source index is checked before growth and resolved again after growth.
// The layout moves the live typed owner, retaining its original deleter.
void transfer(vector_storage&, std::size_t index, const scpp::experiment::element_layout&);
}
