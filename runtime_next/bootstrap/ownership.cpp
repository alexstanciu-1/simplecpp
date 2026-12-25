// The same entry points back the ordinary SDK and the isolated migration SDK.
#include "owner_support.hpp"
#include "general_owners.inc"
#include "exact_owners.inc"

static_assert(alignof(scpp_ir::exact::header) == 8);
static_assert(sizeof(void*) == 8 && sizeof(__SIZE_TYPE__) == 8);
