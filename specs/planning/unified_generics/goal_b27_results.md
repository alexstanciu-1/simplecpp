# B2.7 — checked integer visibility and temporary storage

Doc Status: planning

[Roadmap](runtime_roadmap.md) · [B2.6](goal_b26_results.md) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b27) · [Data](goal_b27_buffer.csv)

The reference is the uncommitted B2.6 compiler copied before edits, built with the same generated publication and native archives on dev002. Both builds retain the production defaults. Measurements explicitly enable compact buffers. No source, metadata, runtime ABI or physical layout changes were needed.

## Numeric conversions

The ordinary checked integer instruction already carries a normalized word, target width and signedness. C++ now uses the same range calculation as LLVM. A noncapturing lambda evaluates the input once. An in-range value already has its required normalized representation. The out-of-range edge calls the published conversion, preserving its failure and unwind semantics. C++ checked byte yield also uses this expression. There is no buffer predicate or table of type pairs.

A separate function transforms a dynamic argument into six provably bounded operands and checks the number of source evaluations. At O2 the previous C++ body had six native checked calls and a 56-byte frame. The new C++ and both LLVM bodies have zero calls and zero stack bytes. The new C++ instructions include `movzwl`, `movzbl`, additions and `lea`. Unproven inputs retain a real range test. The adjacent out-of-range cases verify the finalizer and terminal diagnostic in both backends.

## Scratch lifetime and stack

B2.6 materialized a 16-byte scratch header inside each growth or release helper. Inlining duplicated these slots on normal and exceptional edges. Clang already coalesced some lifetimes. Three optimized allocations did not necessarily mean 48 additional physical bytes.

B2.7 allocates one aligned temporary at function entry only when a private helper is emitted. Each invocation gets its own temporary. The helper overwrites all bytes before use. Native growth and release finish borrowing the scratch before another call or cleanup action runs. On a throwing growth the original owner is unchanged, so unwind can immediately reuse the slot. Normal growth publishes the complete new header and release clears the original. The temporary never owns a cleanup. Owner locations remain distinct, including when two references alias. Task storage, reference forwarding, fields and managed elements retain their existing handling.

| Probe | Optimized LLVM scratch slots before → after | LLVM stack bytes before → after | C++ stack bytes both |
|---|---:|---:|---:|
| One growth | 3 → 1 | 72 → 56 | 8 |
| Four growths, one owner | 6 → 1 | 72 → 56 | 40 |
| Two owners and generic call | 6 → 1 | 120 → 120 | 104 |
| Three owners and generic call | 9 → 1 | 136 → 136 | 152 |
| Three owners, throw, catch and regrow | 24 → 1 | 232 → 200 | 168 |
| Generic one, two, three by reference | 0 → 0 | 56, 136, 232 unchanged | 56, 104, 184 |

The five owner functions went from 48 optimized scratch allocations to five. In the single-growth assembly four saved registers still account for 32 bytes. The stack reservation fell from 40 to 24 bytes. This explains the 56-byte result. Returning to the earlier 24-byte frame would also require addressing register preservation or changing the native boundary. The owner remains 16 bytes. On the combined probe, optimized LLVM IR shrank from 83,421 to 72,049 bytes. These static frame sizes exclude callees and sanitizer instrumentation.

## Measurements on dev002

Clang 18, libc++, O2, no LTO. The [data](goal_b27_buffer.csv) uses previous for B2.6 and compact for B2.7. Median of three round medians, five shuffled builds and 21 shuffled executions per arm per round. Execution was pinned to CPU 6. The first buffer round ran slower across all arms and is included. Timings refer to the two-unit fixture at 4,096 elements. The separate six-conversion driver checks the sum over 4,194,304 function calls per execution.

| Metric | B2.6 C++ | B2.7 C++ | B2.6 LLVM | B2.7 LLVM |
|---|---:|---:|---:|---:|
| Six conversions, ns/call | 7.539 | 1.130 | 1.587 | 1.358 |
| Integer, ns/element | 0.453 | 0.437 | 0.422 | 0.421 |
| Checked byte, ns/element | 1.599 | 0.479 | 0.480 | 0.477 |
| Preconverted byte, ns/element | 0.256 | 0.250 | 0.261 | 0.256 |
| Managed control, ns/element | 153.925 | 153.364 | 158.735 | 158.417 |
| PHP wall ms | 118.110 | 122.609 | 120.427 | 122.894 |
| Lower and emit ms | 1.975 | 2.046 | 1.715 | 1.779 |
| Native compile and link ms | 304.153 | 300.858 | 96.900 | 96.904 |
| PHP peak bytes | 23,608,528 | 23,611,120 | 23,680,320 | 23,686,440 |
| Emitted bytes | 17,938 | 18,016 | 20,288 | 20,565 |
| Optimized IR bytes | 51,814 | 52,488 | 37,945 | 35,836 |
| Stripped executable bytes | 641,080 | 641,160 | 662,080 | 662,080 |

The old C++ checked fill called `checked_int64_to_uint8` per element. Both new fills use `movdqu` and `paddb` with no call on the successful loop. The independent LLVM six-conversion instruction sequence was identical through return at different addresses. Its time difference cannot be attributed to better conversion lowering. The matched 64-byte alignment control measured LLVM checked bytes at 0.476 → 0.475. The separate eight-pass reuse run measured C++ checked bytes at 1.276 → 0.132 and LLVM at 0.259 → 0.257 ns/element. Reused preconverted bytes still favor C++ at 0.131 versus 0.243. No bulk operation was introduced.

## Verification and limits

- Both baseline and current storage probes passed with sanitizer instrumentation. The main probe emits three shared LLVM definitions and zero concrete generic fallbacks. The separate permutation group passed 32 runs. Its 24 shared runs each had 11 shared definitions and zero concrete fallbacks. Forced controls had 20 concrete definitions. Two retained permutation controls passed.
- Compact and retained checks passed 32 runs each across four optimization levels and four policies. Their lifetime checks include allocation failure. The private-header group passed eight success runs and 24 expected failures. The harness uses ASan and UBSan on compiled C++ and ASan on emitted LLVM, with the existing allocation/deallocation mismatch exclusion. No sanitizer frame sizes were used for performance claims.
- The [eligibility matrix](goal_b25_eligibility.csv) matched across 112 runs. The six concrete transport fallbacks remain unchanged. Incremental/fresh comparisons passed 72 compact, 64 retained and 16 permutation edits. The numeric family incremental test passed locally.
- Default CTest reported 975/982. Three host-library tests passed in isolation after removing the extra libc++ search path. The four baseline failures remain compiler style (413 unchanged normalized findings), generator parity (G1 baseline), runtime family contract (frozen strings) and scalar contract (missing key).
- The checked word path remains limited to inputs representable in signed 64 bits and published narrow integer targets. The C++ failure symbol still follows the published integer naming convention. The generator yield contract still selects byte explicitly, and LLVM yield retains its separate checked helper. Floating conversions, entry exit-code rules and descriptor operations retain their existing handling. Private owners still use the direct-word physical classification. No bulk operations, managed optimization, transport expansion or B3 work is included.
