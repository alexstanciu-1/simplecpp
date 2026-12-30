# R2-9 · Recursive physical descriptor composition

Doc Status: planning

[Audit](runtime_2_r29_audit.md) · [Baseline](runtime_2_r28_results.md) · [Physical contract](../../buffer_storage.md)

## Checkpoints

1. Reused the lowered field projection and LLVM aggregate offsets. A four-word record exposed a first-word-only transfer. Writing 76 to its last field now survives storage and retrieval. The same 32-byte shape fails explicitly when the operation needs a 24-byte snapshot. Fixed scratch demand propagates through calls conservatively for all descriptors in a plan.
2. Private callbacks receive their immutable descriptor. A field table records child, offset and dense-owner mode. A common acquisition loop copies fields and rows in order and rolls back completed work in reverse order. Copying compact owners preserves independent contents. Replacement stages before retirement. The grouped tests exercise self-append, reallocation, triple nesting, writable iteration and 26 injected allocation failures across repeated construction and replacement.
3. Exact strong slots use existing retain and release, including final destruction when the last owner resides in the container. A nested update with a reallocating RHS produced 28 (effect 2, result 8). Generic identity spans records, class handles and vectors.
4. Isolated dev002 installation without runtime, runtime_next or the legacy LLVM renderer. The integrated runner with --sanitize passed 220 builds, 185 executions and 31 expected rejections. There were 125 distinct checked executables, some rebuilt for multiple failure injections. ASan and leak checking covered transformed IR with Clang sanitizer linkage. UBSan linkage alone cannot instrument all handwritten IR. The runner inspected 296 object/archive paths, found only libc as a dynamic dependency in 154 programs and no C++ sources or objects. Changing an inner field offset, rebuilding warm and comparing generated LLVM with clean output passed. Installed vector source edits and invalidation also passed.

## Emitted counts by fixture

| Fixture | Owned shared functions | Visible copies | Descriptor constants | Recursive acquisition bodies | Concrete functions |
|---|---:|---:|---:|---:|---:|
| Standard vector | 4 | 4 | 3 | 0 | 0 |
| Nested first and push, integer and string | 4 | 2 | 4 | 1 | 0 |
| Generic identity | 3 | 2 | 4 | 1 | 0 |
| Three vector levels | 3 | 3 | 3 | 1 | 0 |
| Record with string and vector | 2 | 2 | 4 | 1 | 0 |
| Strong identity and relocation | 6 | 6 | 2 | 0 | 0 |
| Nested replacement | 3 | 3 | 3 | 1 | 0 |

Counts use all emitted units before optimization. Visible copies are available_externally definitions. No per-record operation wrappers or concrete generic fallbacks appeared in these fixtures. Composition adds data per distinct shape in each using unit. The vector remains 16 bytes.

## End-to-end measurements

Dev002 CPU 11, Clang 18.1.3, -O1, no debug, LTO, PCH or runtime archive. One benchmark build at a time with a cold private cache then a no-op rebuild. The ordinary Clang executor consumed LLVM directly without a C++ frontend. The IR object phase includes IR reading, optimization and code generation. System GNU ld 2.42. Native wall time includes target qualification and planning. Numbers are milliseconds except RSS (KiB), IR and executable sizes (bytes), malloc calls and median ns per element. Cold and warm builds are single observations. Eleven alternating execution samples after warm-up include process startup. A separately relinked allocation counter verified identical output.

| Workload | ns | malloc | Cold / warm | Qualify / objects / link and publish / native | Cold RSS | IR | Executable |
|---|---:|---:|---:|---:|---:|---:|---:|
| word-buffer | 3.83 | 1 | 368.2 / 242.1 | 190.9 / 29.6 / 25.8 / 247.3 | 86784 | 14414 | 16264 |
| word-vector | 4.38 | 1 | 399.7 / 243.1 | 187.9 / 57.7 / 26.1 / 272.6 | 87296 | 38573 | 16848 |
| inline-buffer | 25.84 | 1 | 451.4 / 242.3 | 192.2 / 113.8 / 26.8 / 333.7 | 88320 | 70037 | 22448 |
| inline-vector | 36.16 | 1 | 490.5 / 242.6 | 189.5 / 144.6 / 27.6 / 362.6 | 88576 | 94020 | 27152 |
| heap-buffer | 54.63 | 300002 | 446.2 / 242.6 | 186.6 / 112.1 / 27.9 / 327.4 | 88320 | 70040 | 22448 |
| heap-vector | 80.74 | 450002 | 503.1 / 246.2 | 196.4 / 148.8 / 28.8 / 374.9 | 88320 | 94023 | 27152 |
| nested-buffer | 142.38 | 400003 | 441.9 / 245.2 | 196.9 / 88.3 / 26.6 / 312.8 | 88320 | 56040 | 21216 |
| nested-vector | 148.02 | 400003 | 446.7 / 254.5 | 195.6 / 90.9 / 28.7 / 316.2 | 88320 | 59304 | 21248 |

Integer uses one million elements, inline and heap use 150,000 strings of 22 and 23 bytes. Nested uses 100,000 copies of a three-integer vector and checks the third element. No indirect call remained in the measured function itself. Out-of-line helpers may still dispatch indirectly. Existing vector medians were 4.44, 36.42 and 82.55 ns under R2-8. Allocation counts and executable sizes stayed unchanged for the matched workloads. The small timing differences do not establish a speedup. Investigate four allocations per nested iteration and extra heap string copies separately.

## Boundaries

Keep the opt-in provider. Inline composition currently covers qualified word fields, strings, strong handles, nested records and compact 32-bit dense owners. Guarded, tagged, custom-destructor inline records, wide or inline buffer fields, arbitrary scratch and other ownership modes need separate qualification. The frame budget still applies. Generic factories returning freshly constructed collections were a separate audit fallback and remain outside these measurements. Hash publication and production selection stay deferred. The style checker still reports pre-existing findings outside the changed files.
