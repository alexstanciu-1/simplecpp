# B2.5 — compact buffers by physical capability

Doc Status: planning

[Roadmap](runtime_roadmap.md) · [B2 baseline](goal_b2_results.md) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b25) · [Eligibility](goal_b25_eligibility.csv) · [Measurements](goal_b25_buffer.csv)

## Four stages

1. Preparation requires Element plus an available range provider. It checks deferred record fields after layout and checks generic substitutions. Storage eligibility is independent of whether the ordinary generic convention can transport an individual element. Lowering projects the existing dense slot. The list of three admitted source types and the parallel layout switch are gone.
2. Concrete and shared writes use the prepared collection operations. Direct word slots retain typed loads and stores. Managed replacement acquires an independent value before retiring the old slot, using the provider for relocation and destruction. The LLVM string-only replacement entry point is gone. A single LLVM header description owns compact and retained offsets. Record layout uses the sequence field map.
3. Layout travels with the actual generic binder. The matrix forwards B from relay_two<A,B> to grow<B>. The grouped program also exercises two record parameters and a method parameter. Whole-buffer identity and writable replacement use ordinary value descriptors with external range evidence. No descriptor is stored in the 16-byte owner. The 24-byte retained representation stays the default.
4. The tests below compare both emitters and forced implementations. The switch remains experimental. No new public runtime ABI or source-level constraint was introduced.

## Eligibility and implementations on dev002

Each row represents an independently compiled two-unit program. Each tests eight definitions, including value copy and replacement of a whole buffer, direct slot operations, forwarding and generic element transfer. The [generator](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/compact_matrix.php) supplies independent values and checks the surviving copy after the source has been cleared.

| Elements | Cases | Shared / concrete per case on each backend |
|---|---:|---:|
| Seven supported integer types and their nullable forms | 14 | 8 / 0 |
| Float and bool, present and nullable types | 4 | 8 / 0 |
| String, two integer enums, plain record, single-string record | 5 | 8 / 0 |
| Explicit shared, weak and ordinary shared class | 3 | 8 / 0 |
| Nullable string, record with string and integer | 2 | 5 / 3 |

All 112 executions passed under address and undefined behavior sanitizers. Per backend the sum over independent programs is 218 shared and six concrete definitions versus 224 concrete when forced. The six remaining instances are put, change and get for both types in the final row. The nullable string lacks ordinary erased transfer support and the larger record exceeds the existing generic scratch convention. Both can still share operations on the entire buffer. In the grouped program each backend emitted 13 shared definitions and zero concrete ones versus 23 forced. B2 had 11 shared and one concrete in a smaller fixture. The writable pass_grow fallback is gone.

The grouped program passed 32 runs across O0, O2, O3 and Os and four sharing policies, plus 72 incremental comparisons. The retained control passed 32 runs and 64 comparisons. The native lifetime test checks failed and successful replacement, aliases, failed acquisition and growth, alignment, allocation counts and final destruction. Nested buffer and vector slots fail preparation in compact mode. The sanitizer environment disables allocation/deallocation mismatch checking for the harness as in B2.

## Remaining boundaries

- Preparation still recognizes provider categories for nullable text and supported flat records. The generic slot transfer and record adapters still distinguish physical representations. A new range policy can require a provider.
- The native LLVM boundary binds four managed policies for string, nullable string, shared and weak. Typed C++ owners bind range policies statically. LLVM still needs to know which header and descriptor ABI is in use. Buffer projections and storage facts remain in calls, signatures and places.
- Nested collections, imported module values and arbitrary composed records are outside this qualification. The matrix is positive coverage of published providers, not proof for every Element. B3 can start with byte storage independently of the two remaining element-transfer fallbacks.

## Regression controls

The retained replay matched B2 across 48 suites and 4,518 applications. It shared 4,278, rejected 32, left 76 unpublished and excluded 132 outside the arity boundary. All 4,472 executions matched expectations, including 472 intended failures. The 57 physical groups recorded 536 applications, 76 shared bodies versus 646 forced implementations and 570 passing executions.

Default preset CTest finished at 978/982 after three successful isolated retries without the include override. As in B2, compiler style (413 unchanged findings after line normalization), generator parity (G1 default), runtime family contract (frozen strings) and scalar contract (missing baseline key) remain red. No baseline was rewritten. Handwritten compiler and support sources added 282 lines, changed 90 and removed 21, pairing replacements inside diff hunks. No tracked generator or generated-source changes.

## Measurements against B2

Both arms enable compact storage and use their own compiler, headers and native archives. PHP 8.5, Clang 18, libc++, O2 without LTO. Median of three runs of the B2 harness, each with five shuffled builds and 21 shuffled executions per arm, pinned execution on CPU 6. Each iteration reserves, fills, scans and drops 4,096 elements. Strings additionally copy the buffer and clear the original. The ready byte is converted before the loop.

| ns per element | B2 C++ | B2.5 C++ | B2 LLVM | B2.5 LLVM |
|---|---:|---:|---:|---:|
| Integer | 0.355 | 0.361 | 0.699 | 0.911 |
| Checked byte | 1.379 | 1.346 | 3.098 | 3.317 |
| Ready byte | 0.244 | 0.244 | 1.166 | 1.385 |
| String | 150.244 | 150.336 | 151.994 | 152.268 |

| Metric | B2 C++ | B2.5 C++ | B2 LLVM | B2.5 LLVM |
|---|---:|---:|---:|---:|
| PHP wall ms | 116.95 | 116.94 | 118.34 | 120.61 |
| Lower and emit ms | 1.829 | 1.840 | 1.610 | 1.659 |
| Native compile and link ms | 292.58 | 295.34 | 125.81 | 118.41 |
| PHP peak bytes | 23,586,560 | 23,612,632 | 23,632,472 | 23,669,448 |
| Emitted bytes | 17,089 | 18,108 | 19,661 | 19,710 |
| Optimized IR bytes | 51,646 | 51,820 | 24,813 | 25,332 |
| Stripped executable bytes | 641,048 | 641,048 | 660,480 | 661,424 |

Stack usage stayed at 24/24/24/152 bytes for C++ and 24/56/24/136 for LLVM in workload order. Empty construction allocates nothing and one reserve plus 4,096 integer appends allocates once.

### LLVM placement control

The integer fill loop kept its instructions but moved from address 0x36640 to 0x367f0, crossing a 64-byte boundary. A separate [control](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/compact_alignment.py) aligned only the first function in copies of the emitted IR and reran all four LLVM arms together. Offsets modulo 64 in workload order were 0/32/0/32 on B2, 48/16/48/16 on B2.5 and 0/32/0/32 on both matched builds.

| LLVM ns per element | Integer | Checked byte | Ready byte | String |
|---|---:|---:|---:|---:|
| B2 ordinary | 0.700 | 3.094 | 1.163 | 151.390 |
| B2.5 ordinary | 0.922 | 3.303 | 1.377 | 151.434 |
| B2 matched | 0.701 | 3.089 | 1.160 | 151.218 |
| B2.5 matched | 0.707 | 3.087 | 1.164 | 153.030 |

This strongly implicates code placement in this executable. Aligning all four functions separately in an earlier diagnostic made the checked byte loop slower on both revisions. No global alignment policy was added. The LLVM byte gap relative to C++ predates B2.5 and survives matched placement.

## Extension — independently forwarded buffer layouts

The results above describe `1599876d1`. The [permutation group](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/permutations/ops.phs) extends it in two source units. PHS free functions now parse a list of distinct binders. Calls with multiple binders still require the complete explicit argument list. A data record still declares at most two parameters and a method adds at most one.

Preparation now recognizes dense storage consistently when discovering the initial collection and each independently projected receiver. The existing call graph maps every child binder through each call edge. A projected function takes its provider list directly from that mapping. A transitive layout use previously also requested a layout from the enclosing result position, which is invalid for a void function that dispatches three calls to a single-buffer cleanup helper. Existing common lowering and both emitters already consume the mapped evidence. No new backend path or arity-specific descriptor convention was needed.

The [caller](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/permutations/main.phs) checks byte, integer, heap string and managed record values. It includes coincident string substitutions with independent storage, nonempty growth, append, reads, replacement, truncation and cleanup. The chain passes through sibling record methods, permutes record and method binders, then swaps and rotates them again. Layout-only forwarding checks that unused value and stride descriptors stay absent.

| Defining unit per backend | Shared definitions | Concrete fallbacks | Forced implementations |
|---|---:|---:|---:|
| Pair swap, rotation and successive permutations | 5 | 0 | 12 |
| Record methods | 2 | 0 | 2 |
| Layout-only growth and cleanup | 4 | 0 | 6 |
| Total | 11 | 0 | 20 |

The [permanent check](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/permutation_check.sh) passed 32 sanitizer executions on dev002 across both backends, four optimization levels and four policies. The 24 shared runs each had zero concrete fallbacks. The eight forced runs are separate controls. Another two retained-header executions passed at O2 with 11 shared definitions per backend. Sixteen incremental comparisons covered changing the subset of required layouts, reordering, a duplicate binder, a missing callee and recovery. The prior 112-case execution matrix matched the published eligibility CSV exactly and all 32 earlier compact runs passed again.

The retained regression replay against `1599876d1` promoted 129 previously blocked free-function applications to shared implementations. Of 4,518 applications across 48 suites, 4,407 shared, 32 rejected as expected, 76 required unpublished combinations and three exceeded record arity. No unexpected concrete or lowering failures occurred in shared mode. The execution comparison covers 4,568 runs including 472 intended failures. The 57 physical groups remain separate regression controls.

The existing generic scratch and provider restrictions described above still apply. The managed record exercised here contains one string. Ordinary writable reference admission also remains unchanged. The method forwards its own fields directly, while free-function calls in the outer program use addressable locals.
