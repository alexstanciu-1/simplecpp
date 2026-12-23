# Composition 1.2 — Construction

Doc Status: planning

2026-12-18 · Baseline `e65b8ed8f` · [Initialization](../../data_initialization.md#construction-of-a-typed-destination) · [Generic promises](../../metaprogramming_contract.md#default-construction)

## C1–C9 review

| Slice | Evidence |
|---|---|
| C1 | Defined live defaults, deferred storage, explicit input requirements and the failure boundary. Storage permission alone cannot authorize construction. |
| C2 | [Default construction](../../../compiler/types/definition.php) selects a source operation. Numeric eligibility uses the published family. Nullable absence and empty handles terminate the query before the payload. |
| C3 | Omitted locals reuse ordinary prepared literals, collection initialization, fixed-array setup or the constructor binder. An explicit argument list still goes through ordinary binding. |
| C4 | Required data inputs and static defaults consult construction eligibility. Existing static syntax and namespace-global initializer restrictions still apply. |
| C5 | Constructor analysis tracks direct initialization of required inline fields. An accessible default constructor runs before the body even when a write follows. |
| C6 | Non-defaultable inline locals use definite initialization alongside required class locals. Reads, borrowing and capture require successful initialization on every incoming normal path. |
| C7 | Deferred locals reuse guarded drops. Constructor rollback records completion ranks in existing field flags. A partially constructed shared owner releases its completed member once. The incomplete record's own destructor never runs. |
| C8 | One constraint parser and one argument checker serve functions, data records and methods. Symbolic bodies must establish the construction and copy promises they use. |
| C9 | [Native fixtures](../../../compiler/tests/compiler_capabilities/value_construction.phs) and [negative and incremental probes](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php) exercise both successful and failing edits. Failed revisions preserve published units. Recovery matches a fresh build and no-op preparation revisits zero bodies. |

## Boundaries

- Existing explicit enum cases, result protocols, module restrictions, required owner rules, reference lifetimes and unique transfers retain their separate checks. No new foreign defaults, nested collection specializations or immovable source declarations.
- A deferred local can be written on multiple paths. Constructor writes use staging so a later throwing replacement preserves the previous value. A future definite-first-write proof could avoid staging in that case.
- A constructor with late, destructible members scans the guarded members for each completed rank on rollback. This gives linear emitted code and quadratic worst-case work on exceptional exit. Ordinary completion does not run that scan.
- The grouped run covers representative capability combinations. It does not certify every module-specific default, generic substitution or control-flow graph.

## dev002 qualification

The root default configure and build presets used PHP 8.5, Clang 18 and libc++. The new group also ran at `-O2` with AddressSanitizer and UndefinedBehaviorSanitizer enabled at the Clang build step, reusing the normal runtime archive. Both executables returned zero and printed `340D7D8D69D9CD2D1XD1D2XD5Y4D4`. This checks the linked programs without claiming whole-runtime instrumentation.

The default suite (`ctest --preset default -j24`) went from 954/979 to 955/980. The same 25 test names failed on both revisions. The suite remains red in existing style, initialization, collection, lowered IR and provider checks. All 27 compiler capability groups passed. The focused run took 1.86 s for construction, 1.91 s for storage and 2.79 s for owner construction. Combining LLVM helper includes in the construction group brought its earlier 3.14 s isolated run below three seconds. The local style checker has the same 376 findings after normalizing paths and line numbers.

On CPU 7 with Xdebug off, 18 fresh processes per revision and fixture alternated baseline/candidate/candidate/baseline. Each process measured whole-program preparation on freshly collected trees, discarded one warmup, and reported the upper median of ten iterations. The table shows medians across processes. Live and peak bytes are PHP memory including compiler code.

| Fixture | Baseline | C1–C9 | Change | Live byte change | Peak byte change |
|---|---:|---:|---:|---:|---:|
| value_storage.phs | 6.530 ms | 6.550 ms | +0.30% | +17,384 | +13,272 |
| authored_generic_records | 13.416 ms | 13.608 ms | +1.43% | +17,944 | +17,960 |

The same two fixtures produced byte-identical output across revisions in both backends. C++ produced 307,803 bytes in nine files and LLVM produced 670,445 bytes in ten files including support. These are preparation measurements and emitted file comparisons. They do not measure end-to-end compile times or new-path execution performance.
