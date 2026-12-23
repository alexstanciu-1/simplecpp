# Installed LLVM consolidation

Doc Status: planning

Baseline `6362bf9f5`. Integration is in progress. Ordinary Clang remains the default. The [audit](llvm_followup_audit.md) defines the two review points. A new SDK publication is required for the revised private service identities.

## Qualification and service identity

The host takes an IR qualification lock, checks the normalized compiler job and digests resolved components. Large files can use two concurrent SHA-256 processes when jobs permit. Isolated dev002 library hashing took 102–103 ms with GNU sha256sum and 120–122 ms with PHP. This measures only digesting the two libraries. Whole-build performance remains open.

Published fixed services separate declaration and policy from ordered physical transport. The SDK validates the recomputed symbol against each published signature. The reference route can still use private C++ recipe identities. The [identity test](../../../compiler/tests/retention/llvm_service_identity.php) covers changes to native implementation spelling, declaration identity, operator, argument transport, reference mode and explicit search-offset policy.

The integrated five-module SDK published locally from LLVM. The [host test](../../../compiler/tests/retention/llvm_independent_host.py) passed with ordinary Clang and an installed executor, including a rehashed manifest with a changed failure convention, tool mutation, object corruption and recovery after a failed sibling. The installed inventory and process trace still need an integrated dev002 replay.

The publisher checks repeated definitions within and across modules before sharing an archive member. The local signature discovery check found 571 entries for the five-module profile and 1,048 for twelve modules, including fixed entries. These counts use existing profile metadata and exclude linking and execution.

### Single baseline observation on dev002

The pre-L5 installed LLVM SDK and compiler built the original Hotel round trip with Clang, libc++, `-O1`, no debug flags, one job, the default linker and a reused runtime archive. Each row used a separate PHP process. The first request had an empty application cache. Removing the public executable link alone restored it from the stored generation, so the relink row below removes the actual generation executable in the disposable test. The body edit changed the printed result from 0 to 1.

| Request | Wall ms | Qualification ms | Objects ms | Link and publication ms | Objects reused |
|---|---:|---:|---:|---:|---:|
| Cold | 490 | 228.6 | 56.6 | 60.2 | 0 |
| No change | 290 | 151.1 | 0.1 | 0.1 | 3 |
| Relink | 350 | 150.5 | 0.1 | 62.6 | 3 |
| Edit | 390 | 150.7 | 26.2 | 62.1 | 2 |
| No change after edit | 290 | 151.5 | 0.1 | 0.2 | 3 |

These are baseline observations only. An integrated paired run is required to assess the change.

## Projections, codecs and installation

Lowering selects physical collection slots. The independent reader uses decoded field names and an immutable lookup index. Parser duplicate state is independent of construction and rollback state. Both emitters share the decision to borrow eligible input or retain a snapshot.

The isolated codec run on dev002 used an LLVM-published SDK with C++, ordinary LLVM and independent LLVM consumers. It covered the 63/64/65-field boundary and diagnostics. On an 8,199-byte input the snapshot path made one allocation of at least 8,192 bytes and the borrowed path made none of that size. Smaller allocations were outside this observation.

The integrated local Hotel round trip printed `37Ada` on both Clang and the threaded executor. Each rebuilt one IR unit and reused two after the value edit, then reused three without linking. Both reported zero application C++ objects and empty adapter and support source inventories.

The [twelve offline module profiles](llvm_module_profiles.md) passed for both publishers **before** migration to the revised identities. Two mysqli variadic calls remain unsupported. The integrated wider publication, sanitizer checks, full differential inventory and isolated build timings remain outstanding. No production switch is proposed from these partial results.
