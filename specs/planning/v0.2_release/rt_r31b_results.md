# RT-R3.1B — Runtime dependency consolidation

Doc Status: planning

Baseline `05c06ae5d`. [Inventory and decisions](rt_r31b_audit.md) · [Contract](../../authored_libraries.md#physical-service-requirements) · [Next storage audit](rt_r32_audit.md)

## Decisions and evidence

1. The inventory separated source permission, physical qualification, external binding selection and delivery. The earlier validator walked the lowered program again, with 46 instanceof tests and 17 scalar opcode references.
2. The pinned migration SDK now publishes schema 2 with scalar storage, element bindings, provider roles, archive symbol ownership and headers. Existing target, layout, ownership callback ABI, dependency index, string contract and file digests still apply. Checked byte conversion ships in the scalar core. Checkpoint 1 passed the scalar storage checkpoint and all four installed text pairs with old enforcement active.
3. Storage uses come from record publication, signatures, places and the existing per-body collection hook. Unused signatures and nested fields count. Generic storage, sparse storage, restricted signatures, closures, globals, generators, exception handling, checked shifts and ranges remain outside this reduced publication. Permission to import a source function stays independent.
4. C++ and LLVM collect the resources they select on each emitted unit. Retained units are revalidated. A sorted library service manifest includes private operations and transitive requirements. The migration SDK rejects missing evidence and unknown requirements. Standard consumers retain legacy compatibility. Checkpoint 2 passed the full installed scalar and text matrices with both enforcement mechanisms active, allowing checked byte conversion in the old guard for the comparison.
5. The recursive validator and the ownership-index profile switch are gone. The C++ source-root and parallel support scans and the LLVM library integer-error text scan were replaced by recorded uses. A follow-up differential probe found that LLVM could issue shifts while C++ needed an unavailable arithmetic header. Both reduced clients now require checked shifts at the common lowering decision. Normal SDK behavior is unchanged by that requirement.
6. On dev002 both scalar consumers and all four text provider/consumer pairs passed. Checks include cross-backend private narrowing, both range failures, ordered effects, allocation failure, partial rollback, ASan and leak detection, UBSan for C++, no-op, last-use removal, clean recovery, link membership and zero application C++ objects for LLVM text clients. The tests omit a real owner symbol from a newly pinned interface while leaving the archive intact. The resident publication test removes each recorded dependency individually on reuse, including a C++ header and LLVM failure symbol.

## Scale and limits

The host profile file fell from 200 to 95 lines. Compiler implementation changes across both backends, lowering, host and package handling total 488 additions and 259 deletions, excluding tests. The consolidation removes a second interpretation of instructions. It adds explicit dependency recording and persistence. The emitter still selects actual calls and headers. The reduced provider groups, storage names, buffer element publications and temporary restrictions remain explicit. This is a closed publisher contract. Archive indexing enumerates definitions and cannot infer arbitrary C ABI signatures. Standard SDK catalog enforcement and semantic equivalence of arbitrary replacement archives are outside this result.

A two-source checked-byte resident probe retained 9 per-unit uses for C++ and 8 for LLVM. PHP live heap from reuse 1 to 100 moved from 27,407,952 to 27,407,984 bytes for C++ and stayed at 27,472,568 for LLVM in the same process. These are whole-process observations including the prepared program, not per-unit costs.

## Installed text sample on dev002

One serial run per revision, milliseconds for initial project build and no-op, including tool startup and SDK verification. Provider publication is separate. This small sample cannot establish a speed change. No runtime algorithm was optimized.

| Provider / client | Initial before / after | No-op before / after | Image bytes before / after |
|---|---:|---:|---:|
| C++ / C++ | 967.6 / 967.4 | 91.5 / 101.8 | 50,200 / 50,200 |
| C++ / LLVM | 433.5 / 389.5 | 250.9 / 238.1 | 50,392 / 50,376 |
| LLVM / C++ | 963.1 / 946.1 | 97.0 / 92.8 | 84,160 / 84,176 |
| LLVM / LLVM | 439.7 / 411.9 | 247.6 / 237.4 | 84,376 / 84,376 |

The final scalar and text sanitizer matrices ran concurrently in 73.01 s and 25.57 s respectively. Peak process RSS reported by GNU time was 122,004 and 125,184 KiB respectively. The full production release suite was not part of this migration checkpoint. RT-R3.2 still owns positive string element publication, borrowing, range transfer and fresh construction. A string slot alone cannot authorize an element descriptor.
