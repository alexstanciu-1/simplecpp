# Composition 1.1 — Storage eligibility

Doc Status: planning

2026-12-18 · Baseline `032a77d2f` · [Contract](../../metaprogramming_contract.md#implicit-storage-capability) · [Storage evidence](../../../compiler/docs/types.md#value-storage-evidence)

## S1–S7 review

| Slice | Outcome |
|---|---|
| S1 | Defined implicit storage and expanded the [grouped checks](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php). No new syntax. |
| S2 | STORABLE intersects across members. IN_PLACE_ONLY propagates like a restriction. The two remaining bits fit the existing 16-bit mask. An artificial immovable member exercises composition without a source feature. |
| S3 | Published scalar kinds establish lifecycle evidence independently of the collection recipes. Clang 18 checked copy construction, nonthrowing move construction, move assignment and destruction for int8, int16 and float64 against the native headers. Generated module types and builders can promise storage alone. |
| S4 | Record preparation folds subobject storage with other member facts. Handles terminate recursion, optionals keep their separate staging rules and results retain their restricted protocol slots. Callables, borrowed segments and generators retain existing escape rules. |
| S5 | Namespace globals and literal-initialized statics combine storage evidence with destination grants. Inference, default construction, field initialization, borrow validity and protocol restrictions keep their own checks. |
| S6 | Symbolic Copyable parameters supply implicit storage without native hooks or layout. Concrete records still own their layouts. Native providers retain target facts and the backend retains its layout adapters. An async task binding is a delivery contract rather than a new source value type. No foreign ABI changes. |
| S7 | Nullable records and authored result payloads share the staged record query. The generator selects collection publication independently of lifecycle. No backend changes. |

The local full publication verified 39 artifacts. Across 115 singleton type definitions, the eight existing queries for inference, instance fields, namespace globals, static and default static properties, enum payloads, value copying and collection copying matched the baseline. This comparison checks the catalog, not every composed program. The local mechanical style check reported the same 376 findings after normalizing line numbers and paths.

## dev002 qualification

The root default configure and build presets used PHP 8.5, Clang 18 and libc++. Both runs of `ctest --preset default -j24` passed 954 of 979 tests. The same 25 IDs failed on both revisions. These include compiler style, list and keyed initialization, collection and indexed operations, lowered IR expectations and generator/provider checks. The full suite remains red. All 26 compiler capability groups passed, including C++ and LLVM execution and fresh versus incremental recovery in PHP, C++, JS and Python syntax. The storage group passed alone in 1.95 s. All 22 default generated compiler artifacts verified.

For each fixture and revision, 18 fresh PHP processes ran on CPU 7 in alternating baseline/candidate/candidate/baseline order with Xdebug off. Each process collected fresh ASTs before timing whole-program preparation, discarded one warmup, and reported the upper median of ten iterations. The table gives medians across processes. Memory is PHP live usage after preparation, including loaded compiler code. Peak usage increased by the same 19,568 bytes in both fixtures.

| Fixture | Baseline preparation | Candidate preparation | Baseline live bytes | Candidate live bytes |
|---|---:|---:|---:|---:|
| value_storage.phs | 6.526 ms | 6.521 ms | 14,838,752 | 14,858,320 |
| authored_generic_records | 13.484 ms | 13.494 ms | 15,390,840 | 15,410,408 |

These are frontend measurements only. The two fixtures emitted byte-identical files across revisions in each backend, 307,893 bytes across nine C++ files and 670,847 bytes across ten LLVM output files including native support. No execution speedup is claimed.

## Boundaries for subsequent work

- Explicit Copyable constraints remain required. Symbolic storage alone grants no by-value transfer.
- Unique fields still need move-only aggregate support. A nullable record containing optional string storage still needs a staging strategy.
- Address stability is representable internally. No source declaration or native import can assert immovability through this work.
- The storage bit carries no size, alignment, pointer or borrow duration. Destination checks and physical providers remain responsible for their own proofs.
