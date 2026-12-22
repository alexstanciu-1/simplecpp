# G3 — writable storage and traversal

Doc Status: planning

Baseline 6ef4e8692. Contracts 13931987b. Integrated code f5f2919c9. The standard SDK remains opt-in.
The [storage contract](../../authored_libraries.md#scoped-collection-storage) and
[traversal contract](../../collection_traversal.md) govern the implementation.

## Stages

1. The installed map now publishes checked replacement separately from insertion. Preparation binds the read and write calls, checks ordinary numeric or text operations and saves converted selectors. An indexed compound cannot reinsert a removed key. A conditional store evaluates its fallback only on absence.
2. Both publication and loading validate the provider's element access and writable traversal grants, field binders, position rule, signature and receiver effects. Preparation retains the grants in the family mask. Lowering projects a checked buffer slot internally and reacquires the path after effects. The selected owner and saved selectors survive those effects. At the checkpoint all four C++ and LLVM provider/client pairs passed the write and conditional groups, including edited, invalid and recovered builds, failures and instrumentation.
3. Value and writable traversal share one bounded loop with transforms. It selects the source once and checks the current extent within the original bound. Writable iteration binds the actual slot inside the protected body. Existing value destinations reuse ordinary assignment. Their delivery, managed record copies, nested buffer replacement and callback re-entry have separate coverage.
4. Mapping, filtering and membership bind the provider's read and construction operations through ordinary calls. The SDK reuses native arithmetic, checked conversion, exception lifetime and catch matching. Static boot errors remain allocation-free until a matching source catch needs an Exception. The string publication was regenerated for the two projected index errors.

## Verification on dev002

Run from the checkout root with a disposable directory under the user's home. The [G3 runner](../../../compiler/tests/compiler_capabilities/collection_access/run.py) builds a source-free consumer from each publication. It shares the SDK runner with G2 and G2E. Use a fresh OUT whenever the provider changes.

```bash
python3 -B compiler/tests/compiler_capabilities/collection_access/run.py OUT --sanitize
python3 -B compiler/tests/compiler_capabilities/standard_collections/run.py OUT --reuse --sanitize
python3 -B compiler/tests/compiler_capabilities/element_eligibility/run.py OUT --reuse --sanitize
php compiler/tests/compiler_capabilities/element_eligibility/matrix.php OUT/cpp-release SCRATCH
php compiler/tests/compiler_capabilities/element_eligibility/matrix.php OUT/cpp-release OTHER_SCRATCH --access
SANITIZE=1 bash compiler/tests/compiler_capabilities/runtime_collections/run.sh
```

| Emission matrix | Prepared and emitted C++ and LLVM | Expected preparation denial | Later failures |
|---|---:|---:|---:|
| G2E eligibility | 119 | 81 | 0 |
| G3 traversal | 174 | 126 | 0 |

The traversal probe exercises 50 spellings across List and Map, each with a fresh binding, existing destination and writable slot. The initial read/write run exposed 24 lowering failures in builders and nested buffers. Reusing physical input snapshots and binding the selected buffer's owner layout resolved all 24. The 21 excluded spellings per operation comprise 11 unpublished in the selected profile, seven semantic restrictions and three lacking range support. These are emission probes. They do not execute all representations.

- Nine G3 programs per pairing passed, plus eight explicit failure cases per pairing. The final replay had 44 ASan/UBSan runs including two failure paths per pairing. Covered owner retention, key mutation, erasure, lazy fallback, narrow overflow, callbacks, early exit, unwinding, source aliases, JS key iteration and C++ paired traversal. Incremental checks compare no-op, operator edit, invalidation and recovery with clean builds.
- Both SDK publications rejected all 22 re-pinned invalid fixtures. G2, G2E and the explicit E/F integration suites passed across both backends. The final delivery and grant changes were followed by the G3 replay, both emission matrices and the SDK validation probes.
- Default preset reached 979/986 in 105.92 seconds at 24 jobs. Both initialization ownership tests and native qualification cache passed separately with CPLUS_INCLUDE_PATH unset. Four failures remain as in G2E — compiler_style, generator_parity, runtime_family_contract and scalar_contract. Normalized local style output has no additional findings.
- Each provider has 22 methods and three private helpers, one additional checked map method since G2E. No concrete provider bodies or client-local provider implementations appeared. The 1/4/8 layout probes had 4/16/32 call sites and zero typed hooks. The four user-written generic forwarding functions still produced four concrete bodies.

## Isolated performance

Existing coordinator workload on dev002 with a prebuilt C++ SDK. Each run appends and inserts 100,000 values and reads them back. Times in milliseconds for standard spellings. Fresh builds and execution are medians of three and nine runs respectively. No-op is one observation. The workload excludes SDK publication and does not measure new traversal operations.

| Client | Fresh build | No-op | Execution | Binary bytes | Peak program KiB |
|---|---:|---:|---:|---:|---:|
| C++ | 1096.24 → 1099.15 | 104.47 → 106.77 | 21.57 → 20.90 | 61616 → 61952 | 8084 → 8084 |
| LLVM | 854.19 → 791.90 | 136.46 → 133.65 | 22.21 → 21.39 | 86824 → 91256 | 8084 → 8084 |

Execution ranges overlap. The measurements preceded the final metadata grant wiring and test extensions. No speedup claim. The larger LLVM executable merits profiling during the performance follow-up.

## Integration and limits

Three agents worked from the contract baseline. The provider and transform work, independent fixtures and coordinator-owned preparation and lowering converged on one integration branch. Parallel fixture development exposed missing SDK arithmetic and exception support early. There was no serial timing control. About 30 minutes elapsed including verification. Compiler changes excluding tests added 554 lines and removed 112. The compiler tests added 431 and removed nine.

G3 grants no public slot references. Writable iteration remains synchronous and scoped. Other authored collections retain their original profile. Suspended provider traversal, optional modules, general provider adapters and the distribution switch remain outside this result. The SDK profile requires rebuilt publications with the new grants and checked map replacement. G4 still owns the remaining native boundaries and default switch.
