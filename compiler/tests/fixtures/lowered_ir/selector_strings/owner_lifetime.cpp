#include "owner_support.hpp"
#include <scpp/string/type.hpp>
#include <cassert>
#include <string_view>

extern "C" scpp_ir::control* scpp_owner_construct_record(const void*, __SIZE_TYPE__,
    scpp_ir::allocation::payload_constructor, scpp_ir::allocation::payload_destructor);

namespace {
int members = 0;
int completed_drops = 0;
struct member {
    member() { ++members; }
    member(const member&) { ++members; }
    ~member() { --members; }
};
struct last {
    bool fail = false;
    last() = default;
    last(const last& source) : fail(source.fail) { if (fail) throw 17; }
};
struct receipt {
    member first;
    scpp::string label{"a heap-backed label containing A\0B", 34};
    last final;
};
void before_drop(void* ptr) noexcept {
    const auto& value = static_cast<receipt*>(ptr)->label;
    assert((std::string_view{value.data(), static_cast<size_t>(value.size())} ==
            std::string_view{"a heap-backed label containing A\0B", 34}));
    ++completed_drops;
}
}

scpp_ir::control* acquire(const receipt& source, bool llvm_abi) {
    if (!llvm_abi) return scpp_ir::own_record<receipt, before_drop>(source);
    return scpp_owner_construct_record(&source, sizeof(receipt),
        [](void* dst, const void* src) { ::new (dst) receipt(*static_cast<const receipt*>(src)); },
        [](void* ptr) noexcept { before_drop(ptr); static_cast<receipt*>(ptr)->~receipt(); });
}

int check(bool llvm_abi) {
    completed_drops = 0;
    scpp_ir::control* published = nullptr;
    {
        receipt source;
        published = acquire(source, llvm_abi);
        assert(members == 2);
        source.final.fail = true;
        try {
            scpp_ir::replace(published, acquire(source, llvm_abi), scpp_ir::drop_shared);
            return 1;
        } catch (int error) { assert(error == 17); }
        assert(members == 2 && completed_drops == 0);
        source.label = scpp::string("changed");
    }
    assert(members == 1);
    scpp_ir::drop_shared(published);
    assert(members == 0 && completed_drops == 1);
    return 0;
}

int main() { return check(false) || check(true); }
