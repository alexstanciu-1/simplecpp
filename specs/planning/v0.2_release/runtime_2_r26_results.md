# R2-6 · Shared physical elements and dense buffers

Doc Status: planning

[Audit](runtime_2_r26_audit.md) · [Contract](../../metaprogramming_contract.md#runtime-2-shared-element-qualification) · [Checks](../../../runtime_2/generic_checks.py) · [Timing harness](../../../runtime_2/measure_shared.py)

Baseline `f15cf5c5f`. The default runtime and legacy emitters stay unchanged.
The isolated target uses the ordinary generic plan, ordered projections, structured instructions, tagged failure return and lexical cleanup edges. A binder can supply one immutable physical descriptor for several roles. Equal physical layouts can also share data across binders. Each position in the signature still means exactly what preparation selected.

## Checkpoints

1. Static qualification now scales trivial stores, indexing, snapshots and overlapping ranges by stride. The 529 integer case catches truncation. Allocation fault injection verifies failure before publication. Byte range comparison remains restricted by preparation.
2. Private shared calls use pointer inputs, caller-owned fresh output and the existing failure word. Identity, ignored borrows, fixed and managed results, replacement, reordered snapshots and failure in a relay passed. The two-source test checks one owner, warm reuse, edited IR against a clean build, recovery after rejection and removal of the last use.
3. The same owner and range emitters now accept projected widths and lifetime operations. Local buffers with empty initializers use a bounded frame based on the largest admitted element, while the actual tag position follows the concrete stride. Both original heap and two-slot inline local probes now share. The permutation fixture reuses the existing compiler test source, including record and method binders.
4. Integration uses the staged compiler and private authored string provider on dev002. No legacy runtime, reference renderer or C++ translation units are needed.
Final dev002 run of `python3 -u check.py final --sanitize` completed in 87.9 seconds. It recorded 158 build attempts, 136 executions, 18 expected rejections, 86 distinct sanitizer fixture executables and 191 inspected objects or archives. All checks passed. The staged snapshot excluded unrelated legacy worktree edits. The repository style checker still reports 18 existing findings.

## Eligibility

| Source | Physical slot | Static storage, shared values and shared dense operations |
|---|---|---|
| byte (uint8) | 1 byte | Qualified. Integer semantics and unsigned byte ordering |
| bool | 1 byte | Qualified. Boolean semantics |
| int | 8 bytes | Qualified |
| float | 8 bytes | Qualified. Binary64 bits preserved |
| string | 24 bytes | Qualified. Acquire, replace, relocate and reverse retirement |
| Buffer as an opaque Element, nested buffer storage, arbitrary record elements | Separate physical requirements | Unqualified |

A buffer field in a record is independently usable. A header-only borrowed heap buffer requires zero physical arguments. Trivial slot copying shares operations by width. Managed descriptors reuse the canonical string owner. These qualifications do not add arithmetic to the abstract Element constraint.

## Implementation counts

Counts per independent fixture before optimization. Data counts include all physical descriptors in the application modules. Helper counts include the dense projected owner, projected range, trivial lifetime and managed child helpers. They exclude static owner helpers, provider code and failure reporting.

| Fixture | Owned shared | Visible copies | Descriptor data | Physical helpers |
|---|---:|---:|---:|---:|
| Whole values | 3 | 0 | 3 | 9 |
| Three-argument relay | 2 | 0 | 3 | 9 |
| Two-source edited identity | 1 | 1 | 2 | 6 |
| Reordered dense operations and methods | 11 | 0 | 3 | 15 |
| Five representations through one inline wide function | 1 | 0 | 3 | 15 |
| Same-owner ranges | 1 | 0 | 2 | 14 |
| Heap and inline locals | 2 | 0 | 3 | 21 |
| Wide capacity failure | 1 | 0 | 1 | 9 |
| Header-only observation | 1 | 0 | 0 | 9 |
| Fresh replacement commit | 1 | 0 | 1 | 9 |

The tests reject unexpected concrete function definitions. Counts are per program and should not be read as a single linked application. Emission still produces unused private helper definitions for some policies. In particular the header-only program contains helpers despite passing no descriptor to the observer.

## Matched performance

dev002, Clang 18.1.3, PHP 8.5.12, CPU 11, production pilot -O1, no LTO. Read the first live slot through a borrowed two-slot inline buffer, summing the value or string length. One warm-up followed by eleven alternating executions. Median includes process startup amortized over one million integer iterations or 300,000 text iterations. Cold and warm builds are single observations in milliseconds. RSS is the cold process-tree maximum reported by GNU time in KiB. IR and assembly sizes are application unit bytes. Binary includes linked support.

| Case | ns/iteration | Cold / warm ms | RSS | Raw IR | Optimized IR | Assembly | Binary |
|---|---:|---:|---:|---:|---:|---:|---:|
| int static | 0.84 | 364 / 241 | 87040 | 13712 | 17051 | 12746 | 16296 |
| int shared | 0.85 | 375 / 249 | 87296 | 19020 | 17285 | 13259 | 16296 |
| 22-byte static | 13.66 | 456 / 247 | 87808 | 21306 | 43956 | 28978 | 22440 |
| 22-byte shared | 10.76 | 484 / 243 | 88064 | 25519 | 45368 | 30032 | 22496 |
| 23-byte static | 18.63 | 456 / 246 | 87808 | 21309 | 43953 | 28979 | 22440 |
| 23-byte shared | 21.17 | 452 / 243 | 87808 | 25522 | 45365 | 30033 | 22496 |

Clang removed the shared first call in all three loops. Assembly for the measured shared caller contained no indirect call. The separately callable generic body retains its descriptor dispatch. Both static string callers retained a call to first. The shared string callers contained two direct byte-owner copy sites. The heap case was about 14% slower. Investigate copy delivery and visibility before making broad performance claims. Integer timings include an optimizer-friendly constant input.

## Remaining boundaries

- Internal sharing only. Installed open generic exports require separate qualification. Ordinary installed library calls remain supported.
- The current scratch proof admits stride up to 24 and alignment up to 8. One local collection policy per qualifying ordinary body, empty initialization, and the existing 2048-byte shared budget. Unproven bodies can still use the existing concrete route.
- Carrier and record element layouts, general Integer operations, HashKey, sparse storage and the authored vector remain separate. Existing numeric module permissions still apply.
- Revisit sharing the logical descriptor arguments only after measuring call pressure. Keep scalar, byte-only and managed semantic permissions independent of physical deduplication.
