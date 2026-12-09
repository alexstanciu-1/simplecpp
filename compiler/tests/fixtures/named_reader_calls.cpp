// Exercise the lowered native entry points for the named private-reader fixture.
#include <scpp/core/scalars.hpp>
#include <cassert>
#include <string_view>

namespace scpp_scalar {
scpp::int64 fn_emptyReads();
scpp::int64 fn_presenceReads();
scpp::int64 fn_presenceOrder();
scpp::int64 fn_localReads();
scpp::int64 fn_snapshotReads();
scpp::int64 fn_snapshotPairReads();
scpp::int64 fn_effectfulSnapshotReads();
scpp::int64 fn_explicitPackReads();
scpp::int64 fn_unpackedPackReads();
scpp::int64 fn_emptyPackReads();
scpp::int64 fn_explicitReadonlyPackReads();
scpp::int64 fn_unpackedReadonlyPackReads();
scpp::int64 fn_emptyReadonlyPackReads();
scpp::int64 fn_scalarReads();
scpp::int64 fn_convertedKeyReads();
scpp::int64 fn_namedReads();
scpp::int64 fn_defaultReads();
scpp::int64 fn_orderedReads();
scpp::int64 fn_forwardReads();
scpp::int64 fn_readonlyForwardReads();
scpp::int64 fn_mutableForwardReads();
scpp::int64 fn_positionalKeyProbe();
scpp::int64 fn_reversedKeyProbe();
}

int main(int argc, char** argv) {
    assert(argc == 2);
    const bool writer = std::string_view(argv[1]) == "writer";
    assert(scpp_scalar::fn_emptyReads() == (writer ? 111146 : 110046));
    assert(scpp_scalar::fn_presenceReads() == (writer ? 1 : 101));
    assert(scpp_scalar::fn_presenceOrder() == (writer ? 7 : 17));
    assert(scpp_scalar::fn_localReads() == (writer ? 8846 : 4646));
    assert(scpp_scalar::fn_snapshotReads() == (writer ? 5800 : 5811));
    assert(scpp_scalar::fn_snapshotPairReads() == (writer ? 5699 : 5632));
    assert(scpp_scalar::fn_effectfulSnapshotReads() == 49);
    assert(scpp_scalar::fn_scalarReads() == (writer ? 11 : 1111));
    assert(scpp_scalar::fn_convertedKeyReads() == 2);
    assert(scpp_scalar::fn_namedReads() == 24);
    assert(scpp_scalar::fn_defaultReads() == 5577);
    assert(scpp_scalar::fn_orderedReads() == 8);
    assert(scpp_scalar::fn_forwardReads() == (writer ? 969857 : 668857));

    assert(scpp_scalar::fn_readonlyForwardReads() == (writer ? 9957 : 5757));

    assert(scpp_scalar::fn_mutableForwardReads() == (writer ? 9975 : 6475));

    assert(scpp_scalar::fn_explicitPackReads() == (writer ? 96 : 56));
    assert(scpp_scalar::fn_unpackedPackReads() == (writer ? 964 : 564));
    assert(scpp_scalar::fn_emptyPackReads() == 0);

    assert(scpp_scalar::fn_explicitReadonlyPackReads() == (writer ? 94 : 44));
    assert(scpp_scalar::fn_unpackedReadonlyPackReads() == (writer ? 944 : 444));
    assert(scpp_scalar::fn_emptyReadonlyPackReads() == 0);

    const bool reference_key = std::string_view(argv[1]) == "reference-key";
    const auto check_key = [&](auto probe) {
        assert(probe() == (reference_key ? 681 : 680));
    };
    check_key(scpp_scalar::fn_positionalKeyProbe);
    check_key(scpp_scalar::fn_reversedKeyProbe);
}
