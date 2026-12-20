# Goal 13 — Physical destinations through shared calls

Doc Status: planning

Baseline `76360f0d8` on `codex/unified-generics`. The two-hour run used the local WSL checkout for edits and a disposable copy under the dev002 account's home directory for sustained work. The published runtime ABI, source permissions and ordinary reference convention are unchanged. Shared functions and their callers must be regenerated together because their **private** descriptor lists can change.

## Review decisions

1. Keep sharing enabled for the covered cases. All 4,278 executable applications now share, including 188 that stopped in lowering. The 240 other cases retain their earlier classification.
2. Prioritize a safe fresh-slot append for an already-widened scalar. The 32-tag C++ probe shows enough headroom to justify testing a production implementation against aliasing and allocation failure. Keep the existing path available for managed and borrowed inputs.
3. Review the private reference convention before changing the 47 remaining ordinary and callback cases. An address alone cannot distinguish a compact field from a full-word collection slot. A width must travel with the address whenever the same concrete callee can receive both. Preserve the existing native ABI at external boundaries.
4. Keep publication of missing hash layouts and direct three-parameter declarations separate. Neither is required to correct a physical write to an existing slot.

## What changed

Preparation can answer two independent questions. Which values can this operation produce? How is this particular destination stored? A negative compact enum can occupy one byte in a field, yet the same tag can occupy eight bytes in a vector or hash. A write that updates only the low byte can leave a stale sign in the other seven.

* [Preparation](../../../compiler/04_analyze/prepare/element_contract.php) records the written parameter positions and their symbolic binders. Private parameter writes keep their own snapshots. A shared callee receives a descriptor for each live destination, including two positions with the same binder. [Call binding](../../../compiler/05_backend/lowering/scalar_ir.php) adapts the descriptor to the selected place. The original addresses stay live through aliasing, argument permutation and exceptions.
* [Element lowering](../../../compiler/05_backend/lowering/elements.php) checks compound results against the declared integer limits, then commits to the actual storage width. Overflow leaves the destination intact. Writable traversal and a helper receiving the traversal slot use the same physical information.
* [Vector delivery](../../../compiler/05_backend/lowering/element_collections.php) borrows equal-width values and widens compact tags with their signedness when the collection uses a word. A direct vector-to-vector snapshot retains the collection representation. The same rule covers insertion, indexed replacement, fill and traversal.
* [Hash qualification](../../../compiler/types/hash.php) reuses the established integer and string key policies for compact integer, enum and boolean values stored as words. A lookup reads a word into scratch space when the output is narrower, then publishes only the declared bytes. String reads construct directly into the output. Fixed `int` and `string` keys now work with a symbolic value parameter.
* [Record projections](../../../compiler/04_analyze/prepare/record_projection.php) carry the entry descriptor only for a table that receives writes, even through a forwarded call. Read-only tables still need their lookup policy. A free function with a later collection or multiple independent collections can reuse the same declaration-ordered places. The single-receiver convention remains available.
* [C++ emission](../../../compiler/05_backend/emit_cpp/function.php) requests vector storage when it emits a vector operation. This covers definitions in other source files even if the first collection in the signature is a hash. LLVM uses its existing physical width switch and one private, always-inlined widening helper per consuming unit.

Examples from the implementation

```php
$storage = $destination ?? $this->iteration_destination($local);
$provider = $storage ?? $this->element_descriptor($type);
```

```cpp
if (word < low || word > high) throw std::out_of_range("integer_cast_out_of_range");
const auto* src = slot_bytes(word, storage.stride);
```

The last cross-check combined independent field widths and argument order. A free helper accepting an output field before a table was still discovering the value type from argument zero. Forwarding now uses the projected declaration order. The new cohort crosses eight value layouts, two key types, seven operations and two call shapes. A neighboring byte checks that the write fits the selected field.

## Differential coverage

The [48-suite matrix](goal13_matrix.csv) compares the same generated programs on the earlier compiler, this compiler and its forced-specialization control. The earlier compiler ran in unified mode with caller visibility. All three current visibility policies agree per case, including on the ordered provider lists after normalization. The forced route is a separate control and keeps its own limitations.

| Outcome | Earlier unified | Current unified | Forced specialization |
|---|---:|---:|---:|
| Shared | 2,042 | 4,278 | 0 |
| Specialized | 2,048 | 0 | 4,087 |
| Blocked in lowering | 188 | 0 | 191 |
| Expected semantic diagnostic | 32 | 32 | 32 |
| Unpublished runtime combination | 76 | 76 | 76 |
| Unsupported declaration arity | 132 | 132 | 132 |
| Total | 4,518 | 4,518 | 4,518 |

The 188 recovered applications all previously reached the incompatible-reference diagnostic. They comprise 45 free-function cases, 45 method cases, 28 direct traversal cases, 14 nested traversal cases and 56 reordered table-to-field cases. The forced route also blocks three earlier compact enum comparisons. Of the 76 publication gaps, 72 concern `hash<int8,K>` or `hash<int16,K>` and four are earlier vector probes. The arity boundary concerns three direct type parameters. Two type parameters on a receiver plus one on a method are executable.

Each policy and the forced control ran 559 grouped programs on each backend, including 59 deliberate checked failures. All 4,472 executions passed. A group can still execute when some substitutions are unavailable on the forced route. Only rows that actually emitted enter that route's native group. The test scripts use C++23, libc++, Clang ASan and UBSan, `-O2`, exit status and exact output. The LLVM harness adds address instrumentation to generated definitions. Direct LLVM instructions do not get C++ frontend UBSan checks. Leak detection remained enabled and the harness disabled ASan's allocation/deallocation mismatch check.

## Does sharing survive multiple bindings?

[Physical scaling](../../../compiler/tests/compiler_capabilities/unified_composition/physical_scale.php) takes 536 of the same assertions, gathers all substitutions of each declaration into one caller and moves the declarations to an independent module. This distinguishes actual sharing from success on isolated applications. [Counts per group](goal13_physical.csv) sum implementations across 57 independently built programs. Helpers count as declarations. Caller-visible copies of the same provider are excluded.

| Route | Shared bodies | Concrete bodies | Total |
|---|---:|---:|---:|
| Earlier unified | 43 | 458 | 501 |
| Current unified | 76 | 0 | 76 |
| Forced specialization | 0 | 646 | 646 |

The reduction against the previous compiler is 425 bodies, or 84.8%. Nine groups initially failed to build under each unified C++ policy because the definition unit lacked the vector storage header. The caller unit happened to have it. The final replay passed all 114 executions per route across both backends, including each unified policy, the earlier compiler and forced specialization.

The five existing scaling grids also passed all 400 executions across both backends and both routes. These 6,015 applications in 100 programs retained 400 unified bodies versus 24,156 forced implementations. The grids include 4,096 value, 343 integer, 512 predicate, 1,000 optional and 64 string-enum substitutions. Their scope overlaps the capability matrix.

## Correctness findings

1. A direct compound update during writable hash traversal could change a signed 32-bit value from negative to positive and leave the old high bytes, or do the reverse. The intermediate build failed eight grouped runs. The corrected 166-case arithmetic cohort covers all five admitted compounds through direct, forwarded and method paths, including six failures that verify preservation of the old entry.
2. Ordinary writable traversal of a string-keyed hash without a key binding still needs a destination for the selected key. Missing storage caused invalid C++ and an LLVM null write. The ordinary and generic probes now include keys with embedded zero bytes.
3. LLVM now declares the initialization callback required by owner construction even for a scalar-only record with an authored destructor. The earlier backend could reference an undefined initializer.
4. Explicit checked extraction of native result payloads now uses the same copy as a typed destination. The filesystem test checks calls, names and conditional sources. A failed replacement produces exactly `1:3` followed by `carrier_no_value` on stderr, proving one selection and preservation of the previous local value.

### Lifetime, incremental updates and limits

The [native lifetime harness](../../../compiler/tests/compiler_capabilities/unified_composition/lifetime.cpp) checks signed and unsigned 8-, 16- and 32-bit destinations in both parameter orders with adjacent guards, full-word values and checked overflow. It also injects failures at acquisition, replacement and result delivery. Both backends passed at `-O0`, `-O2`, `-O3` and `-Os`. The shared vector suite passed its seven fixtures on both backends at `-O0` and `-O2`, with forced, shared, visible and inline variants.

The [incremental replay](../../../compiler/tests/compiler_capabilities/unified_composition/edits.php) compared fresh and resident outputs for 8 ordinary and 78 method or projection changes per backend and policy, 516 comparisons in all. These include changes to a leaf's written parameter, table lookup becoming replacement and reverting, a collection changing argument position, changing enum width, diagnostics and recovery. The independent slot replay added 44 changes per backend across PHP, C++, JavaScript and Python sources.

The 1,127 reference cases, 261 resumptions and 26 checked failures passed in 1,056 grouped runs across both routes, both backends and four optimization levels. The [separate conflict sweep](../../../compiler/tests/compiler_capabilities/unified_composition/diagnose_slots.sh) remains open.

| Mixed-width reference case | Cases | Earlier unified passes | Current unified passes | Current forced passes |
|---|---:|---:|---:|---:|
| Generic view, forwarded view and equality | 24 | 24 | 24 | 0 |
| Generic field writer | 8 | 0 | 8 | 0 |
| Struct, class and owner borrows | 24 | 0 | 0 | 0 |
| Callback views and paired callbacks | 16 | 0 | 0 | 0 |
| Live vector aliases to concrete callees | 7 | 0 | 0 | 0 |
| Total per backend | 79 | 24 | 32 | 0 |

All 47 remaining unified cases stop at lowering before a wider access could touch adjacent bytes. Ordinary functions and concrete callbacks still need a separate decision about their private reference convention. Copying a live reference into a temporary would hide writes and change alias behavior. The compact native `hash<byte,int>` also has a distinct table layout with no equivalent shared policy in the existing LLVM support archive. This work does not publish new types or add an ABI entry point.


## Project checks and known failures

The clean default preset built with 24 jobs on dev002. The unfiltered `ctest --preset default -j24` run passed 975/982 tests. A second clean build enabling JSON, filesystem and process modules passed 996/1,004. The optional build was tested during development and the affected tests were rerun after final edits.

Each unfiltered run included three failures from the host's exported libc++ include path. Repeating only `compiler_list_initialization_ownership`, `compiler_keyed_initialization_ownership` and `native_qualification_cache` without `CPLUS_INCLUDE_PATH` passed all three on each build. Together the runs cover 978/982 default and 999/1,004 optional tests. Keep the unfiltered failures visible.

* `compiler_style` reports the same 413 findings as the earlier compiler after line-number normalization.
* `generator_parity` reports G1 default baseline drift. `runtime_family_contract` finds drift in the frozen string artifacts. `scalar_contract` cannot find a baseline key. The frozen baselines were left intact.
* Optional `compiler_json_native` still declares forbidden whole-result parameters, replaces whole results and tests old emitter details. It needs a new fixture for legal lifetime and incremental operations. The independent lowered JSON module test passes.

Twelve optional-module checks failed on a targeted replay of the committed compiler. Eleven now pass. Alongside the compiler fixes, the examples and test fixtures use the current result success check, typed payload extraction and canonical boolean output. The tests still exercise the runtime paths. The current source contract prohibits using `isset` to ask whether a result succeeded.

The on-demand unified generics, records, collections, callbacks and shared vectors suites passed. All 28 changed PHP files passed lint. Checksums matched for 57 compiler, test and example files in the dev002 test copy. The separate append experiment ran on dev002. The [PHP comparison tool](../../../compiler/tests/compiler_capabilities/unified_composition/compare.php) ran locally on the retrieved evidence. It reproduced the matrix byte for byte, accepted reordered rows and rejected duplicates, swapped outcomes with identical totals, a changed diagnostic and an inverted binder order. Generated test applications and build outputs remain outside Git.

## Performance on dev002

Five fixtures ran in three rounds. Each fixture used two backends and five configurations, with nine timed builds, 33 executions and three size inspections per configuration. The totals are 450 timed builds and 1,650 timed driver runs. The driver validates nine workloads per run. Each pair below is the visible build of `76360f0d8` → the visible build with this work. The CSVs also include shared bodies without caller visibility and forced specialization of the baseline.

Hardware and tools were an AMD Ryzen 9 5950X, Linux x86-64, PHP 8.5.12 with Xdebug off, Clang and LLD 18.1.3, C++23, libc++, `-O2 -g0`, one compile job and one linker thread. No LTO, PCH or compilation cache. The build reuses runtime archives and the driver object. The first four fixtures use 250,000 calls per sample, the collections fixture uses 50,000. Timed runs use CPU 6. The microbenchmarks measure the listed operations and their setup, with no extrapolation to a whole application.

### Median build times in milliseconds

Lowering and emission are inside PHP wall time. Frontend and backend are cumulative Clang trace times, with the optimizer inside the backend. A zero frontend value means no trace event was recorded. Link includes the Clang driver. Native and total are wall times, with total spanning PHP through linking. Independently computed medians need not sum.

| Fixture | Backend | PHP | Lower and emit | Frontend | Backend work | Optimizer | Link | Native wall | Total wall |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Methods | C++ | 125.64 → 124.08 | 2.92 → 2.85 | 272.75 → 275.03 | 31.94 → 32.91 | 19.80 → 20.28 | 48.15 → 48.44 | 398.50 → 403.94 | 521.82 → 528.43 |
| Methods | LLVM | 124.08 → 126.15 | 2.72 → 2.72 | 24.02 → 23.77 | 25.91 → 25.55 | 13.23 → 13.72 | 50.90 → 49.58 | 166.30 → 159.13 | 289.04 → 281.52 |
| Composition | C++ | 120.21 → 115.89 | 1.77 → 1.79 | 97.20 → 97.61 | 25.46 → 25.32 | 14.73 → 14.63 | 48.82 → 48.62 | 217.26 → 219.55 | 337.99 → 336.06 |
| Composition | LLVM | 121.36 → 121.26 | 1.75 → 1.73 | 0.00 → 0.00 | 22.50 → 23.46 | 12.09 → 13.09 | 46.89 → 47.66 | 111.50 → 111.87 | 234.11 → 234.32 |
| Destinations | C++ | 125.23 → 125.30 | 2.61 → 2.92 | 338.93 → 238.44 | 24.29 → 45.87 | 12.75 → 27.39 | 48.82 → 47.31 | 463.27 → 383.46 | 588.43 → 509.45 |
| Destinations | LLVM | 126.74 → 125.42 | 2.57 → 2.89 | 24.50 → 23.84 | 23.71 → 36.84 | 10.23 → 19.05 | 48.17 → 47.98 | 156.43 → 168.39 | 282.24 → 294.25 |
| Tables | C++ | 127.07 → 123.66 | 3.57 → 3.07 | 314.99 → 280.05 | 34.26 → 48.20 | 17.01 → 28.42 | 49.09 → 48.27 | 446.20 → 424.40 | 573.84 → 548.87 |
| Tables | LLVM | 128.29 → 126.42 | 3.43 → 3.01 | 69.67 → 70.25 | 32.59 → 40.41 | 14.71 → 19.97 | 49.65 → 50.37 | 208.63 → 226.42 | 339.07 → 347.14 |
| Collections | C++ | 125.93 → 127.47 | 2.25 → 2.32 | 143.97 → 144.19 | 40.38 → 40.70 | 24.66 → 24.84 | 48.62 → 47.99 | 284.08 → 283.05 | 408.26 → 407.46 |
| Collections | LLVM | 126.22 → 127.95 | 2.20 → 2.19 | 0.00 → 0.00 | 33.85 → 34.69 | 18.33 → 19.41 | 46.89 → 48.68 | 119.43 → 124.97 | 245.60 → 255.35 |

### Space in bytes

Emitted bytes cover C++ and LLVM source files. Optimized IR is textual and includes symbol names. The text column measures the native .text section. The stripped size includes linked support. Peak is the PHP process allocation reported by the compiler.

| Fixture | Backend | PHP peak | Emitted | Optimized IR | Text | Stripped |
|---|---|---:|---:|---:|---:|---:|
| Methods | C++ | 24180768 → 24216192 | 44847 → 45517 | 35611 → 36172 | 422649 → 422713 | 638976 → 639072 |
| Methods | LLVM | 24333264 → 24414808 | 29989 → 30755 | 20147 → 20548 | 542377 → 542425 | 834968 → 835032 |
| Composition | C++ | 23680320 → 23720208 | 21890 → 22194 | 24681 → 24669 | 422489 → 422489 | 638736 → 638736 |
| Composition | LLVM | 23838432 → 23879264 | 20668 → 20668 | 20132 → 20120 | 425625 → 425625 | 644720 → 644720 |
| Destinations | C++ | 23996656 → 24145064 | 25697 → 39457 | 33559 → 55207 | 422345 → 423449 | 638704 → 640032 |
| Destinations | LLVM | 24232832 → 24318600 | 17256 → 37635 | 20369 → 40972 | 431417 → 432377 | 657016 → 658120 |
| Tables | C++ | 24239016 → 24207632 | 47010 → 50737 | 60915 → 65472 | 423897 → 424489 | 640800 → 641344 |
| Tables | LLVM | 24389864 → 24378504 | 30730 → 41047 | 38879 → 49064 | 543721 → 544409 | 837208 → 837848 |
| Collections | C++ | 24323880 → 24359800 | 29047 → 29767 | 43890 → 44778 | 424729 → 424809 | 641400 → 641512 |
| Collections | LLVM | 24475592 → 24575736 | 22192 → 23472 | 27188 → 28108 | 439705 → 439737 | 668256 → 668320 |

### Median nanoseconds per operation

| Workload | C++ | LLVM |
|---|---:|---:|
| Methods · read | 1.10 → 1.09 | 1.31 → 1.09 |
| Methods · branch | 1.75 → 1.75 | 1.97 → 1.75 |
| Methods · string output | 109.60 → 109.35 | 111.56 → 110.64 |
| Composition · replace | 1.75 → 1.75 | 1.97 → 1.97 |
| Composition · string output | 98.17 → 98.16 | 98.53 → 98.50 |
| Destinations · constant | 2.00 → 1.12 | 2.00 → 1.34 |
| Destinations · store | 1.97 → 1.09 | 1.98 → 1.31 |
| Destinations · i8 constant | 3.51 → 1.75 | 3.95 → 1.98 |
| Destinations · u32 | 4.38 → 2.85 | 6.13 → 3.73 |
| Destinations · relay | 2.63 → 1.75 | 2.62 → 1.97 |
| Destinations · pair | 2.62 → 1.75 | 2.62 → 1.98 |
| Destinations · append tag | 20.80 → 23.22 | 27.36 → 26.28 |
| Destinations · replace tag | 20.80 → 20.12 | 31.08 → 28.03 |
| Destinations · string store | 98.89 → 99.95 | 101.97 → 101.42 |
| Tables · bool read | 79.93 → 80.42 | 84.52 → 83.42 |
| Tables · int read | 78.90 → 80.71 | 84.05 → 85.02 |
| Tables · u16 read | 80.39 → 80.70 | 84.87 → 83.83 |
| Tables · u32 insert last | 80.61 → 80.52 | 87.10 → 84.78 |
| Tables · int fixed | 79.27 → 79.61 | 83.03 → 83.41 |
| Tables · i32 relay | 123.13 → 116.59 | 128.42 → 123.89 |
| Tables · enum replace | 87.99 → 89.39 | 93.38 → 94.40 |
| Tables · u32 method | 120.01 → 113.50 | 126.33 → 123.02 |
| Tables · string replace | 244.26 → 242.88 | 250.75 → 252.49 |
| Collections · int loop | 1.09 → 1.09 | 1.09 → 1.09 |
| Collections · forward | 1.09 → 1.09 | 1.97 → 1.96 |
| Collections · transfer | 22.66 → 21.57 | 24.32 → 24.31 |
| Collections · string loop | 181.62 → 182.86 | 184.50 → 185.84 |
| Collections · string grow | 436.56 → 435.54 | 447.92 → 444.91 |
| Collections · int table | 15.82 → 15.77 | 26.56 → 26.56 |
| Collections · int lookup | 5.26 → 4.60 | 6.35 → 6.14 |
| Collections · text table | 5.04 → 5.04 | 7.67 → 7.45 |
| Collections · text lookup | 17.19 → 17.95 | 18.61 → 18.60 |

Full median data for [Methods](goal13_methods.csv), [Composition](goal13_composition.csv), [Destinations](goal13_destinations.csv), [Tables](goal13_tables.csv), [Collections](goal13_collections.csv).

### Reading the results

The methods and composition builds stayed within 3% of the earlier total wall time. The destinations build saved 79 ms of total C++ wall time, mainly in the frontend. The LLVM build added 12 ms. On the same fixture, optimized LLVM text grew from 20,369 to 40,972 bytes while the stripped executable grew by 1,104 bytes. The earlier compiler emitted smaller calls to out-of-line concrete bodies. The scanner counted zero direct references to shared `@scpp_g_` bodies in the visible workloads. It does not count concrete helpers, runtime calls or all indirect calls.

The store benchmark writes a generic reference parameter backed by a scalar local. It fell from 1.97 to 1.10 ns in C++ and from 1.98 to 1.31 ns in LLVM. The checked constant increment roughly halved on both. Transfer and lookup held up well. The C++ compact tag append rose from 20.81 to 23.22 ns. LLVM fell from 27.36 to 26.28 ns. The replacement workload improved on both. The string and hash results vary by operation.

During tuning, replacing repeated LLVM widening switches with a single private helper reduced the destination fixture from 51,469 to 37,635 emitted bytes. The two samples had similar optimized IR sizes and identical stripped sizes. A vector-to-vector snapshot can already use its destination layout. Avoiding a second conversion there restored the optimizer's ability to eliminate the remaining shared calls in the visible transfer probe.

Benchmarking ran from 13:42:04 to 13:49:00 UTC on dev002. The last forwarding correction landed during that interval. Re-emitting all five fixtures on the final compiler, with both current visibility settings and both backends, produced identical files for all 20 configurations. There was no observed API retry or unexplained interval exceeding four minutes.

### Isolating compact tag append

The [separate probe](../../../compiler/tests/compiler_capabilities/unified_composition/append_experiment.py) regenerates both compilers' visible bodies. One variant also changes the C++ append leaf in a disposable copy. It exercises a fresh vector with either one append or 32 appends, validating every tag and the aggregate checksum. Times include selection of a positive or negative tag, allocation, growth, verification and destruction. The unit is **ns per entire sequence**. Each row has 33 executions. Nine interleaved native builds per variant reuse the driver and runtime with the flags above. These extra measurements exclude PHP generation and the experimental rewrite. They measure the native portion only. The end-to-end single-append build comparison is in the main table.

| Backend and operation | One tag | 32 tags |
|---|---:|---:|
| C++ earlier | 20.91 | 114.50 |
| C++ current | 23.36 | 202.22 |
| C++ experimental fresh slot | 20.26 | 91.16 |
| LLVM earlier | 27.47 | 305.70 |
| LLVM current | 26.39 | 245.07 |

In the earlier C++ output the concrete function grew the vector and stored a word. The shared body now widens the tag into private scratch and goes through `append_copy`. In the experiment only the widened case writes scratch into a fresh slot and publishes the new size after the copy. Equal-width inputs keep the usual path. This tests the cost of the general copy and the optimization opportunities it obscures. The change to the 32-tag C++ executable added 144 stripped bytes over current output. The existing LLVM implementation improved against its own baseline but remains slower than the C++ experiment.

**Production still uses the general append.** A growth operation can invalidate a borrowed input. The next step is to carry the already-staged, trivial word fact from `lowered_slot_input` to append, then check growth from an alias, managed copies, exception rollback and both emitters. Inferring safety in an emitter from descriptor inequality alone would couple it to the caller's choice of scratch storage.

| Count | Backend | Variant | Frontend ms | Backend ms | Optimizer ms | Link ms | Native wall ms | Emitted bytes | Optimized IR bytes | Text bytes | Stripped bytes |
|---:|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 1 | C++ | Experiment | 237.78 | 47.78 | 29.07 | 48.30 | 380.94 | 40,049 | 56,837 | 423,545 | 640,160 |
| 1 | C++ | Earlier | 333.10 | 24.05 | 12.66 | 49.03 | 450.17 | 25,697 | 33,535 | 422,345 | 638,704 |
| 1 | C++ | Current | 239.63 | 46.12 | 27.60 | 47.80 | 379.68 | 39,457 | 55,183 | 423,449 | 640,032 |
| 1 | LLVM | Earlier | 24.29 | 23.67 | 10.08 | 47.26 | 150.34 | 17,256 | 20,329 | 431,417 | 657,016 |
| 1 | LLVM | Current | 23.88 | 36.58 | 19.18 | 48.08 | 162.77 | 37,635 | 40,932 | 432,377 | 658,120 |
| 32 | C++ | Experiment | 239.54 | 50.95 | 30.90 | 48.87 | 387.21 | 40,347 | 58,638 | 423,625 | 640,256 |
| 32 | C++ | Earlier | 338.80 | 27.92 | 14.46 | 48.76 | 467.30 | 25,987 | 45,804 | 422,793 | 639,168 |
| 32 | C++ | Current | 242.41 | 48.66 | 29.24 | 48.62 | 391.32 | 39,755 | 56,527 | 423,513 | 640,112 |
| 32 | LLVM | Earlier | 24.75 | 25.73 | 10.89 | 43.23 | 150.66 | 18,130 | 32,092 | 431,785 | 657,400 |
| 32 | LLVM | Current | 24.14 | 37.62 | 19.66 | 46.15 | 163.67 | 38,509 | 42,634 | 432,425 | 658,184 |

## Reproduction on dev002

Use the repository's root presets with Clang 18, libc++, LLD, PHP 8.5 and Xdebug disabled. Put the working copy, matching generated dependencies, reference export of `76360f0d8`, compiler scratch and output under the dev002 account's home directory. Set `REFERENCE` to the reference root and `out` to a new absolute directory. Use the same runtime archives for both. The optional module build is needed for the benchmark harness. Run the default preset in a separate clean copy without the three module switches for the default suite.

```bash
export XDEBUG_MODE=off TMPDIR="$out/tmp" ASAN_OPTIONS=alloc_dealloc_mismatch=0
mkdir -p "$TMPDIR"
cmake --preset default -DSCPP_ENABLE_JSON=ON -DSCPP_ENABLE_PROCESS=ON -DSCPP_ENABLE_FILESYSTEM=ON
cmake --build --preset default -j24
ctest --preset default -j24
env -u CPLUS_INCLUDE_PATH ctest --preset default -j3 -R '(initialization_ownership|native_qualification_cache)$'

src=compiler/tests/compiler_capabilities/unified_composition
for policy in shared visible inline; do
    SCPP_GENERIC_VISIBILITY="$policy" bash "$src/run.sh" "$out/$policy"
done
for route in forced previous; do
    export SCPP_SHARED_GENERICS=0 SCPP_GENERIC_VISIBILITY=visible
    compiler=compiler
    if [[ $route == previous ]]; then
        export SCPP_SHARED_GENERICS=unified
        compiler="$REFERENCE/compiler"
    fi
    mkdir "$out/$route"
    for suite in $(php "$src/matrix.php" --list); do
        php "$src/matrix.php" "$out/$route/$suite" "$compiler" '/.*/' "--$suite"
        if [[ $route == forced ]]; then bash "$src/native.sh" "$out/$route/$suite"; fi
    done
    php "$src/physical_scale.php" "$out/physical-$route" "$compiler"
    bash "$src/native.sh" "$out/physical-$route" "$compiler"
done
php "$src/compare.php" "$out"/{previous,forced,visible,shared,inline} > "$out/compared.csv"
cmp "$out/compared.csv" specs/planning/unified_generics/goal13_matrix.csv
export SCPP_SHARED_GENERICS=unified
for policy in shared inline visible; do
    export SCPP_GENERIC_VISIBILITY="$policy"
    php "$src/physical_scale.php" "$out/physical-$policy"
    bash "$src/native.sh" "$out/physical-$policy"
done
for grid in values integers tags predicates optional; do
    if [[ $grid == values ]]; then bash "$src/scale.sh" "$out/$grid"
    else bash "$src/scale.sh" "$out/$grid" "--$grid"; fi
done
bash "$src/slots.sh" "$out/slots"
bash "$src/diagnose_slots.sh" "$out/conflicts"
for round in A B C; do
    for fixture in methods composition destinations tables; do
        python3 -B "$src/../unified_generics/measure.py" "$out/$fixture$round" "$REFERENCE" "--$fixture"
    done
    python3 -B "$src/../unified_collections/measure.py" "$out/collections$round" "$REFERENCE"
done
python3 -B "$src/append_experiment.py" "$out/append" "$out/destinationsA" "$REFERENCE"
```

The measured comparison sharded suites across workers. The commands above give the serial equivalent. The conflict runner records expected lowering limitations separately. Generated programs stay outside Git.

## Change inventory

Counts compare the changed files with `76360f0d8`. A paired replacement counts as one changed line. Only unpaired lines count as additions or removals. Documentation includes the seven aggregated CSV files. Generated applications, logs and unrelated workspace changes are excluded.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and native helpers | 278 | 118 | 14 |
| Tests and benchmark tooling | 1,197 | 102 | 5 |
| Examples | 0 | 13 | 0 |
| Documentation and evidence | 458 | 2 | 0 |
