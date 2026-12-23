# Goal T — physical composition results

Doc Status: planning

T1–T8 ran against post-K-C `cbf347e51` through integration `01a377745`. Review the performance and provider boundaries below before refreshing the LLVM independence inventory. No default, public constraint, record ABI size or ownership policy changed.

## Eligibility

On dev002 the default Clang build had numeric, JSON, datetime, IO and filesystem enabled. Layout facts SHA-256 was `390b499a413e43866a5a8e70eb200b1234147070f4cbb82fc219bca25f18000f`. Installed release SDK pin prefixes went from `158cca7a52a1` to `a68a8229861e` for C++ and from `3cbaf501ce67` to `fc9df8292318` for LLVM.

The original audit's rows enumerate **27** types despite reporting 26. The refresh includes both the denied unique owner and the nullable enum. Each accepted source reached preparation, lowering and both text emitters. Counts below are per publication. Rows overlap. The two installed publishers agreed.

| Probe | K-C accepted | T accepted | Denominator |
|---|---:|---:|---:|
| Checkout generic copy | 25 | 26 | 27 |
| Checkout compact buffer | 18 | 24 | 27 |
| Installed generic copy | 37 | 38 | 50 |
| Installed buffer | 34 | 38 | 50 |
| Installed list / map, each | 35 | 38 | 50 |
| Installed traversal, six modes | 210 | 228 | 300 |
| Composition copy / buffer / list / map | 28 / 20 / 21 / 21 | 32 / 32 / 32 / 32 | 33 each |
| Composition traversal | unmeasured | 192 | 198 |

The [matrix](../../../compiler/tests/compiler_capabilities/element_eligibility/matrix.php) distinguishes eleven unpublished applications in this SDK (six integer widths, three nullable widths and two JSON providers) from denied `unique<S>`. All 830 expectations per installed SDK matched. The remaining checkout range gaps are legacy native `vector<int>` and `hash<int,string>`. Installed authored collections compose recursively. A missing native range provider does not change source copy semantics.

## Physical operations and checks

- The [record descriptor](../../../compiler/05_backend/native/buffer_record.hpp) now describes a guarded child or tagged alternative in the existing field words. Width 0 with nonzero extent carries a live-byte offset. Width 1 identifies a case number in the extent word. Widths 32 and 64 keep their buffer meaning. The guard publishes after acquisition and stays live on a moved-from shell through physical discard. The tag is copied first. Partial construction unwinds only completed active children. Keep producers and support headers together.
- [Provider checks](../../../compiler/tests/compiler_capabilities/element_eligibility/providers.sh) ran twelve available native profiles individually and inside records on both backends. Six grouped applications per backend covered the profiles, both builders, JSON reader, document and combined fields including shared reader progression. Other module profiles remain unmeasured.
- [Installed tests](../../../compiler/tests/compiler_capabilities/element_eligibility/run.py) ran eleven groups across four publisher/client pairings, each normally and with sanitizers. Checks include absence versus zero, payload case changes, derived exception identity on unwind, free functions, captured receivers and final release. Bound receivers use a closure. Borrowed callbacks and whole unique copies stay rejected. Documents survive three nested list/map shapes and a record method permuting three independent descriptors through two- and one-binder calls.
- Incremental checks compare output to clean runs after field reorder, authored destructor edits, invalidation, recovery, removal of a helper file and reintroduction. Unchanged builds require zero rebuilds and no relink. The [range test](../../../compiler/tests/compiler_capabilities/libraries/record_ranges.cpp) injects failures during guarded and alternative copies, checks live counts and discards moved-from shells. Both nested families passed sanitizer runs at depths 1, 2, 4 and 8. Sanitizer coverage applies to instrumented clients and test libraries, with prebuilt support archives reused.
- Generic gate passed 244 capability and 16 storage checks (39/43 Element, 11/43 HashKey, 7/43 Integer). Carrier provider relocation, alternate explicit-only extraction and retirement passed. Focused CTest selection passed 156/157. `compiler_stable_hash_native` rejects a transitive `numeric/scalars.hpp` include on both K-C and T with this module profile. Leave that independent dependency issue open. The PHP style check has the same 448 diagnostic lines as K-C. No full-suite claim.

## Implementation and adapter counts

Each archive exports 23 collection methods plus three private helpers exactly once. Per client the document group defines five shared generic bodies, exceptions three, enums one and callables one. The gate found zero concrete generic fallbacks in these four groups. In LLVM the documents group still produces a C++ binding unit with 13 functions and two layout objects. Exceptions require one function and one layout in one unit. Enums and callables require none in these fixtures. These counts describe the samples and do not imply LLVM independence.

Six published nullable collections share [one canonical class](../../../compiler/types/carrier.php) keyed by payload identity. The runtime keeps its concrete C++ structs. Publication supplies storage symbols, headers, extraction permissions, precompiled helpers and the legacy optional table binding. The same payload can still have distinct semantic and physical responsibilities.

```php
return $published[spl_object_id($payload)] ??= new self($payload, $storage, $field, $homogeneous, $implicit);
```

[Preparation](../../../compiler/04_analyze/prepare/element_provider.php) requires both the semantic capability and a usable range for every alternative.

```php
if (!Generic_Capabilities::supports_element($payload->type) || !self::range($payload->type)) return false;
```

Repeating the audit's PHP singleton / instanceof line count with this publication gives the following. Parentheses show the vector/hash subset. The metric counts matching lines, not branches.

| Area | K-C | T |
|---|---:|---:|
| Parsing | 14 (0) | 14 (0) |
| Types | 118 (11) | 118 (11) |
| Analysis | 181 (4) | 181 (4) |
| Shared lowering | 541 (100) | 532 (99) |
| C++ / LLVM emission | 12 (3) / 0 | 12 (3) / 0 |
| Host | 5 (1) | 5 (1) |
| Generator PHP | 20 (1) | 20 (1) |
| Generated PHP | 892 (96) | 886 (90) |

A separate search for the six physical nullable collection names dropped from 25 to zero lines in shared lowering and five to zero in LLVM PHP. Two C++ emitter lines remain. Generated carrier PHP fell from 3,029 to 2,576 lines and all generated type PHP from 12,041 to 11,600. Generated ABI data retains 14 lines naming concrete bindings. Five shared lowering lines still reference concrete result/collection classes. Broader native vector and hash transport, result wrappers and LLVM application adapters need a fresh phase 5 inventory. This consolidation does not remove all concrete compiler knowledge.

## Cost on dev002

Matched installed LLVM SDK per revision, Clang 18.1.3, libc++, C++23, -O1, no debug information, one job, system linker, no PCH, reused runtime archives. Alternate clean output directories and revision order, discard the first build per lane, report medians of five builds and five checked executions per build. Three unchanged invocations use the last output. The workload repeats 100,000 copies of a record containing an integer and heap string through generic duplicate, vector append, map replacement, reads and vector clear. Every program prints 3000000. Times include process startup. This is a shared managed-record workload available on both revisions.

| Metric | C++ K-C → T | LLVM K-C → T |
|---|---:|---:|
| Clean wall ms | 1,340 → 1,340 | 900 → 910 |
| Native wall ms | 1,166 → 1,174 | 727 → 742 |
| Qualification ms | 4.05 → 4.09 | 593 → 600 |
| Main Clang frontend ms | 314 → 338 | IR input |
| Main optimizer / codegen ms | 59 / 56 → 65 / 63 | 4.8 / 9.8 → 5.1 / 9.7 |
| Link ms (LLVM includes publication) | 55 → 55 | 58.8 → 58.7 |
| Unchanged wall ms | 116 → 115 | 161 → 161 |
| Peak KiB | 129,024 → 129,024 | 113,408 → 113,152 |
| Generated source / IR bytes | 57,373 → 58,523 | 27,203 → 27,203 |
| Executable bytes | 816,536 → 816,544 | 815,880 → 816,040 |
| Execution ms | 42.187 → 45.055 | 42.481 → 47.363 |

Clang time traces sample a separate main-unit compile. Nested phases cannot be added to wall times. LLVM object work was 77.3 → 76.6 ms. Execution regressed **6.8% and 11.5%**. An earlier build also reproduced the direction in 32 randomized runs per lane, with byte-identical LLVM units between revisions. Investigate the changed shared record walk and linked support code before attributing cost to emission. Benchmark guarded versus plain fields separately. No optimizer flags or specialized algorithms were added to compensate.
