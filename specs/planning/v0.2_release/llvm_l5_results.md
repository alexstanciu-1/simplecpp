# Installed LLVM consolidation

Doc Status: planning

Baseline `6362bf9f5`. Integration is in progress. Ordinary Clang remains the default. The [audit](llvm_followup_audit.md) defines the two review points. A new SDK publication is required for the revised private service identities.

## Qualification and service identity

The host takes an IR qualification lock, checks the normalized compiler job and digests resolved components. Large files can use two concurrent SHA-256 processes when jobs permit. Isolated dev002 library hashing took 102–103 ms with GNU sha256sum and 120–122 ms with PHP. This measures only digesting the two libraries. Whole-build performance remains open.

Published fixed services separate declaration and policy from ordered physical transport. The SDK validates the recomputed symbol against each published signature. The reference route can still use private C++ recipe identities. The [identity test](../../../compiler/tests/retention/llvm_service_identity.php) covers changes to native implementation spelling, declaration identity, operator, argument transport, reference mode and explicit search-offset policy.

The integrated five-module SDK published locally from LLVM. The [host test](../../../compiler/tests/retention/llvm_independent_host.py) passed with ordinary Clang and an installed executor, including a rehashed manifest with a changed failure convention, tool mutation, object corruption and recovery after a failed sibling. The installed inventory and process trace still need an integrated dev002 replay.

## Projections, codecs and installation

Lowering selects physical collection slots. The independent reader uses decoded field names and an immutable lookup index. Parser duplicate state is independent of construction and rollback state. Both emitters share the decision to borrow eligible input or retain a snapshot.

The isolated codec run on dev002 used an LLVM-published SDK with C++, ordinary LLVM and independent LLVM consumers. It covered the 63/64/65-field boundary and diagnostics. On an 8,199-byte input the snapshot path made one allocation of at least 8,192 bytes and the borrowed path made none of that size. Smaller allocations were outside this observation.

The integrated local Hotel round trip printed `37Ada` on both Clang and the threaded executor. Each rebuilt one IR unit and reused two after the value edit, then reused three without linking. Both reported zero application C++ objects and empty adapter and support source inventories.

The [twelve offline module profiles](llvm_module_profiles.md) passed for both publishers **before** migration to the revised identities. Two mysqli variadic calls remain unsupported. The integrated wider publication, sanitizer checks, full differential inventory and isolated build timings remain outstanding. No production switch is proposed from these partial results.
