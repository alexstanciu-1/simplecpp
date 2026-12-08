// The selected function owns its vector. Inspect it as exception cleanup reaches its destructor.
#include <scpp/detail/vector_application_storage.hpp>
#include <cassert>
#include <cstdlib>
#include <cstring>
#include <exception>
#include <new>
#include <cstdint>

#ifdef LLVM_OBSERVER
extern "C" int64_t fn_append_rows(int64_t);
#else
namespace scpp_scalar { int64_t fn_append_rows(int64_t); }
using scpp_scalar::fn_append_rows;
#endif

static int budget = -1;
static int observed;
void* operator new(std::size_t n) {
    if (budget == 0) throw std::bad_alloc();
    if (budget > 0) --budget;
    if (auto* p = std::malloc(n ? n : 1)) return p;
    throw std::bad_alloc();
}
void operator delete(void* p) noexcept { std::free(p); }
void operator delete(void* p, std::size_t) noexcept { std::free(p); }

using Storage = scpp::detail::vector_storage;
static void check_unwind(const Storage* rows) {
    if (std::uncaught_exceptions() == 0) return;
    assert(rows->size() == 2);
    for (int i = 0; i < 2; ++i) {
        int64_t fields[3];
        std::memcpy(fields, rows->slot(i, sizeof(fields)), sizeof(fields));
        assert(fields[0] == 10-i && fields[1] == i-10 && fields[2] == i+1);
    }
    ++observed;
}
extern "C" void __real__ZN4scpp6detail14vector_storageD1Ev(Storage*);
extern "C" void __wrap__ZN4scpp6detail14vector_storageD1Ev(Storage* p) {
    check_unwind(p);
    __real__ZN4scpp6detail14vector_storageD1Ev(p);
}
extern "C" void __real__ZN4scpp6detail14vector_storageD2Ev(Storage*);
extern "C" void __wrap__ZN4scpp6detail14vector_storageD2Ev(Storage* p) {
    check_unwind(p);
    __real__ZN4scpp6detail14vector_storageD2Ev(p);
}
int main() {
    budget = 1; // Reserve two. Both spare-capacity appends must succeed without allocating.
    assert(fn_append_rows(2) == 1713);
    budget = 1; // The third append is the first growth allocation.
    try { fn_append_rows(3); assert(false); }
    catch (const std::bad_alloc&) {}
    assert(observed == 1);
    budget = -1;
    assert(fn_append_rows(3) == 2436);
}
