# Physical descriptors A4–A6

Doc Status: planning

2026-12-17 · [Goal queue](physical_type_descriptors.md#goal-queue) · [A1–A3 evidence](physical_descriptor_a1_a3.md)

The tables use **original A1 baseline → A3 → A6**. The first two snapshots correspond to `1d534bdd1` and `db0847992`. A6 is the working compiler after the changes below. Brackets give the 25th and 75th percentiles around each median.

## Findings

**Compilation stayed close to baseline.** Relative to A3, full builds changed by +0.44% for C++ and −0.04% for LLVM. Compared with A1, the differences were −0.56% and +0.34%. All three interquartile ranges overlap on each backend. LLVM emission alone rose by 0.043 ms from A1, with no corresponding increase in PHP wall time. The resident project used 16,224 fewer bytes than A3. The largest increase in live lowering memory from A3 was 224 bytes on managed field writes. No-change native driver time went from 0.737 to 0.782 ms across all six slices. The separate resident PHP no-change probe moved from 0.428 to 0.426 ms. No additional units rebuilt.

**Execution depends on the path.** The median of the original 25 workload changes versus A3 was −0.08% for each backend. Compared with A1 it was +0.06% for C++ and +0.13% for LLVM. All four original benchmark executables stayed byte-identical. On the additional saved-return benchmark, a successful absent payload was 11.8% faster in C++ and 9.1% faster in LLVM than A3. A successful present string was 6.5% and 7.5% faster. These results apply to the two-finalizer workload. They do not predict ordinary string or result performance.

**One regression was sensitive to linking.** C++ saved false and true sentinels took 3.1% and 3.4% longer in the combined program. A 48-pair repeat confirmed about 6.32 → 6.54 ns for each. The optimized wrapper had the same instructions and resolved call targets after normalizing addresses. Its entry moved from `0x32f10` to `0x32f20`. Relinking the same objects with a sentinel-only driver placed both wrappers at `0x32260`. Across 48 pairs of 1,048,576 calls per state the medians were 6.559 → 6.555 ns and 6.742 → 6.748 ns. This is consistent with sensitivity to code placement. It does not isolate a particular hardware cause. Keep the combined measurements in future comparisons. No alignment flag or forced specialization was added.

**Recommendation.** Keep the consolidation. It reduces duplicate control flow and leaves native layouts intact. Review the saved-return measurements before B1. Runtime visibility, allocation policy and nullable storage elimination remain separate decisions.

## What moved

- **A4.** [Lowering](../../../compiler/05_backend/lowering/carriers.php) resolves the physical source once into clear, wrap or assign. Record member copies also use this operation. Clear cannot throw. Wrap and assign retain their exceptional paths. C++ renders the selected instruction and LLVM uses the corresponding existing helper. The nullable wrapper, deep copy, pinning and runtime ABI remain intact.
- **A5.** [Record initialization and transfer](../../../compiler/05_backend/lowering/optional_records.php) share the fresh return, staged copy and finalizer paths. A saved return now loads the error or sentinel only on the failed edge. The success path constructs or transfers the payload before publishing presence. Consuming a successful unique clears the source guard. A fresh caller slot needs no retirement. Existing destinations still stage a potentially throwing copy. Scalar and aggregate `take` use the same success guard as owner decode. The guard keeps failed reads from overwriting the destination.
- **A6.** [Split layout membership and payload conversion](../../../compiler/05_backend/lowering/declarations.php) share one lookup. Prepared projections distinguish true sentinels for `isset`, and prepared conversions supply the sentinel word. Nullable `??=` uses ordinary short selection. Distinct layouts, owner operations, native recipes and the separate error and sentinel fields remain where physically necessary.

The LLVM emitter no longer matches source types. Its helper selection is now

```php
$name = 'scpp_nullable_string_' . $step->op->name;
```

A saved aggregate return reuses the ordinary transfer after successful finalization.

```php
$this->copy_optional_record($this->optional_record_parts($result), $this->optional_record_parts($saved), consume: true, fresh: true);
```

## Verification on dev002

- All **154,872** decisions in the [write matrix](carrier_closeout.md) matched the saved stage observations byte for byte. Preparation rejected 76,194 as expected. Each backend ran the other 78,678 with identical exit codes and output. All 72 formation checks, 1,150 restriction checks and 714 runtime-state checks matched. The 68 admitted formation cases and 714 state cases bring the executable total to **79,460 per backend**.
- Re-emitted all 292 native batches from the same manifests. Rebuilt 72 batches per backend with changed emitted files and reused the prior executable for the other 74 per backend only after verifying identical names and file contents. All executables were run again. A second emission after the final constructor-style cleanup matched every replayed file (79,606 C++ and 79,751 LLVM-side files). The changed batches used the harness's Clang `-O0` configuration, with `opt-18` verification of changed LLVM batches, separately from performance tests.
- The final default suite passed 952 of 977 in 90.66 s with `ctest --preset default -j24`. All 26 capability fixtures passed. The same 25 test names failed as at A3, including style, collection and provider checks. This compares failure names only. The updated value storage fixture took 2.26 s in isolation. Local checks and native timings are separate.
- The initial default run exposed one additional check tied to old `??=` label names. The [updated check](../../../compiler/tests/coalesce_assignment.php) follows the actual branch targets and verifies the RHS literal and store lie on the absent path in PHP, C++ and JS syntax. Focused local PHP lint, style checks on eight files, revision recovery and whitespace checks passed.

[Value storage](../../../compiler/tests/compiler_capabilities/value_storage.phs) covers self-assignment, clearing, detached copies and failed RHS evaluation. The [Linux x86-64 native probe](../../../compiler/tests/compiler_capabilities/nullable_string_borrow.cpp) links into each emitted program. It forces the next allocation to fail during wrap and whole-value assignment, then checks the old address, old contents and pins across assignment, reset and reuse. A writable pin still targets its old value. The original source and replacement remain independent. [Generalized results](../../../compiler/tests/compiler_capabilities/generalized_results.phs) covers nested finalizers, absent success, present text, a real error and both boolean sentinels alongside existing unique forwarding, failure and destructor traces.

## Physical output

All four original benchmark executable pairs and corresponding generated kernels remained byte-identical across all three revisions. The [A1 size and allocation tables](physical_descriptor_a1_a3.md#physical-evidence) still apply. The 16 carrier workloads had identical wrapped new/delete counts. A successful `result<int>` still allocates once per invocation in C++ and twice in LLVM for this driver. The carrier program requested 34 plans per backend compared with 32 at A3, still constructing nine. The vector control requested zero. The first carrier lowering retained 444,496 → 444,232 → 444,160 bytes with LLVM selected.

The additional saved-return workload exercises changed code. The table counts the generated kernel, textual optimized LLVM IR, static call or invoke sites in that IR, linked text and full executable size. A1 and A3 agree. The LLVM support adapter was identical throughout.

| Backend | Emitted bytes | Optimized IR bytes | Call sites | .text bytes | Executable bytes |
|---|---:|---:|---:|---:|---:|
| C++ | 18,757 → 18,757 | 62,548 → 62,832 | 232 → 232 | 411,609 → 411,625 | 979,376 → 979,392 |
| LLVM | 29,467 → 29,341 | 27,619 → 27,581 | 123 → 123 | 412,025 → 412,073 | 986,000 → 986,048 |

Counted with Clang `-O3 -S -emit-llvm`, `opt-18 -passes='default<O3>,verify'` and `llvm-size-18 -A`. Static site counts include cold paths. They cannot establish how often an instruction executes.

## Reproduction conditions

Same dev002 Ryzen 9 5950X, Linux x86-64, PHP 8.5.12 CLI, Clang/LLVM 18.1.3, libc++, C++23, `-O3`, no debug info, function and data sections, LLD with section GC. One job pinned to CPU 7. No PCH, compiler cache or LTO. The runtime archive was reused. No filesystem cache flush. The original carrier and vector sources, drivers, flags and input sizes are described in [A1](physical_descriptor_a1_a3.md#measurement-protocol). Revisions alternate in all six permutations. Benchmarks start after the native matrix and default suite finish. Each program checks its output. The additional LLVM driver links the generated runtime bindings for the checked error path.

## Full builds

Six forced rebuilds per revision and backend in ms, using all six orderings of the three revisions. PHP includes process startup and output. Clang frontend and LLVM optimization and code generation are cumulative nested time-trace totals for the application, driver and support objects. Native wall includes compiler driver overhead and link. Total sums PHP and native wall. The separate verifier and executable checks were outside those times.

| Measurement | C++ | LLVM |
|---|---|---|
| PHP process | 115.2 [114.8–117.9] → 113.7 [112.9–114.6] → 115.4 [113.4–116.6] | 114.5 [114.0–115.1] → 115.2 [115.0–115.5] → 115.1 [113.9–116.2] |
| Clang frontend | 1,208.3 [1,202.4–1,214.8] → 1,197.1 [1,191.8–1,205.4] → 1,201.9 [1,198.7–1,214.0] | 2,137.7 [2,133.1–2,145.7] → 2,147.5 [2,137.7–2,161.8] → 2,146.0 [2,137.4–2,151.4] |
| LLVM optimization and code generation | 78.0 [77.8–78.3] → 78.0 [77.7–78.4] → 78.3 [78.0–78.5] | 244.5 [243.0–244.5] → 243.7 [243.3–244.1] → 244.0 [243.0–245.4] |
| LLD link | 36.0 [35.7–36.7] → 35.7 [35.5–36.6] → 35.5 [35.2–36.6] | 36.1 [35.5–36.4] → 36.2 [35.4–36.6] → 36.2 [36.2–36.5] |
| Native wall | 1,375.1 [1,369.6–1,381.0] → 1,364.1 [1,357.1–1,372.0] → 1,367.2 [1,364.2–1,381.1] | 2,553.7 [2,550.6–2,565.8] → 2,564.7 [2,552.8–2,582.5] → 2,564.3 [2,552.7–2,577.6] |
| Total | 1,491.4 [1,484.4–1,498.0] → 1,476.6 [1,471.3–1,485.8] → 1,483.1 [1,477.2–1,497.2] | 2,670.1 [2,665.0–2,680.3] → 2,680.5 [2,667.9–2,698.0] → 2,679.3 [2,668.6–2,690.5] |

### Compiler phases

Separate 24-run fresh-process probe in ms. Preparation includes reading the module. Lowering includes publication. The two memory rows are medians in bytes.

| Measurement | C++ | LLVM |
|---|---|---|
| PHP wall | 111.741 [111.071–112.757] → 111.882 [111.146–112.946] → 111.611 [111.045–112.609] | 111.751 [111.212–113.070] → 112.043 [111.478–113.090] → 111.789 [111.144–112.683] |
| Preparation | 6.736 [6.663–6.779] → 6.701 [6.643–6.760] → 6.685 [6.633–6.746] | 6.687 [6.625–6.754] → 6.656 [6.593–6.742] → 6.621 [6.587–6.780] |
| Lowering | 2.977 [2.969–3.005] → 2.998 [2.968–3.019] → 2.995 [2.955–3.017] | 2.951 [2.929–2.982] → 2.945 [2.925–2.994] → 2.957 [2.931–3.018] |
| Emission | 1.313 [1.305–1.325] → 1.300 [1.291–1.316] → 1.301 [1.289–1.305] | 1.337 [1.325–1.347] → 1.366 [1.350–1.386] → 1.380 [1.372–1.395] |
| PHP peak | 22,318,488 → 22,317,824 → 22,301,528 | 22,369,936 → 22,369,272 → 22,352,944 |
| Additional backend peak | 507,608 → 505,280 → 505,208 | 535,632 → 533,304 → 533,232 |

### Incremental C++ builds

Three sessions with six measured cycles after startup. Rebuild only objects whose emitted source changed. Check the executable after each step. The total includes resident PHP, manifest and hash checks, compilation and linking. Times are ms.

| Edit | Units emitted / objects rebuilt | PHP | Clang frontend | LLVM backend | Link | Native wall | Total |
|---|---|---|---|---|---|---|---|
| local | 1 / 1 | 1.839 → 1.852 → 1.921 | 40.34 → 40.45 → 40.56 | 2.85 → 2.87 → 2.86 | 34.97 → 35.14 → 35.07 | 96.84 → 97.67 → 97.31 | 98.69 [98.11–100.53] → 99.59 [98.12–100.56] → 99.21 [98.34–100.61] |
| layout | 2 / 1 | 1.776 → 1.798 → 1.782 | 40.38 → 40.70 → 40.49 | 2.84 → 2.85 → 2.86 | 34.83 → 34.86 → 35.20 | 96.78 → 96.91 → 97.69 | 98.55 [97.68–99.67] → 98.67 [98.35–101.21] → 99.46 [97.55–100.77] |
| warm | 0 / 0 | 0.617 → 0.642 → 0.649 | 0.000 → 0.000 → 0.000 | 0.000 → 0.000 → 0.000 | 0.000 → 0.000 → 0.000 | 0.124 → 0.138 → 0.138 | 0.737 [0.732–0.752] → 0.780 [0.742–0.833] → 0.782 [0.745–0.834] |

A separate resident project edited the used field itself for nine sessions of 40 measured cycles. Counts and bytes are medians.

| Edit | Bodies prepared | Units emitted | PHP, ms | Resident PHP usage, B |
|---|---|---|---|---|
| local | 1 → 1 → 1 | 1 → 1 → 1 | 0.959 [0.949–0.970] → 0.963 [0.955–0.975] → 0.960 [0.950–0.972] | 21,902,884 → 21,905,300 → 21,889,076 |
| layout | 1 → 1 → 1 | 2 → 2 → 2 | 0.927 [0.919–0.937] → 0.928 [0.921–0.937] → 0.924 [0.917–0.933] | 21,910,396 → 21,912,812 → 21,896,588 |
| warm | 0 → 0 → 0 | 0 → 0 → 0 | 0.428 [0.422–0.433] → 0.427 [0.423–0.434] → 0.426 [0.421–0.432] | 21,910,300 → 21,912,716 → 21,896,492 |

### Repeated lowering

Six processes per revision and fixture, each lowering the same prepared program 13 times with fresh publications and discarding the first two iterations. Retained bytes measure growth between starting publication and completing lowering with the units still live.

| Fixture | Lowering, ms | Retained during lowering, B |
|---|---|---|
| carriers | 2.346 [2.310–2.365] → 2.344 [2.315–2.380] → 2.338 [2.306–2.362] | 227,232 → 225,464 → 225,512 |
| carrier_value_arguments | 10.543 [10.477–10.646] → 10.585 [10.513–10.706] → 10.563 [10.445–10.653] | 926,928 → 924,208 → 924,208 |
| generalized_results | 8.881 [8.776–8.960] → 8.807 [8.740–8.881] → 8.762 [8.669–8.867] | 1,107,944 → 1,103,416 → 1,102,056 |
| managed_field_writes | 7.088 [7.044–7.177] → 7.119 [7.062–7.202] → 7.079 [7.053–7.186] | 711,176 → 711,704 → 711,928 |
| nullable_results | 4.420 [4.396–4.470] → 4.357 [4.326–4.409] → 4.340 [4.309–4.381] | 531,776 → 528,440 → 528,608 |
| owner_collection_storage | 3.698 [3.615–3.737] → 3.699 [3.645–3.745] → 3.669 [3.636–3.727] | 363,568 → 363,568 → 363,568 |
| owner_construction | 10.904 [10.815–11.011] → 10.922 [10.789–11.074] → 10.936 [10.759–11.043] | 1,265,664 → 1,265,664 → 1,265,664 |
| record_references | 2.193 [2.174–2.220] → 2.210 [2.172–2.226] → 2.185 [2.175–2.210] | 221,728 → 221,728 → 221,728 |
| value_storage | 8.294 [8.227–8.380] → 8.289 [8.211–8.357] → 8.247 [8.207–8.384] | 1,324,272 → 1,317,456 → 1,316,584 |

## Execution

18 runs per revision, workload and backend. The 3,240 samples include 16 carrier workloads, nine integer vector controls and five additional return paths. Carrier timings are ns per invocation over 256 passes through 1,024 inputs. Vector timings are ns per element using four warmups and `max(4, floor(2000000 / size))` passes. Saved returns used 512 warmups and 65,536 timed invocations per state.

The additional driver calls the two functions in [the grouped result fixture](../../../compiler/tests/compiler_capabilities/generalized_results.phs) through integer wrappers. The text wrapper uses `take` with a preexisting nullable string and adds the length of the selected text or error message to the finalizer count. The sentinel wrapper adds one for true to the finalizer count. Expected sums per invocation are 2, 9, 7, 1 and 2, respectively.

| Workload | C++ | LLVM |
|---|---|---|
| `nullable` | 1.093 [1.093–1.105] → 1.097 [1.093–1.113] → 1.093 [1.093–1.109] | 1.093 [1.087–1.093] → 1.093 [1.093–1.109] → 1.093 [1.087–1.110] |
| `success` | 20.237 [20.161–20.310] → 20.280 [20.231–20.322] → 20.283 [20.196–20.429] | 35.912 [35.484–36.051] → 35.932 [35.807–36.076] → 35.861 [35.654–36.089] |
| `fallback` | 1.760 [1.742–1.796] → 1.755 [1.102–1.768] → 1.767 [1.757–1.786] | 1.975 [1.328–1.986] → 1.975 [1.974–1.985] → 1.985 [1.974–1.995] |
| `sentinel` | 1.763 [1.756–1.772] → 1.766 [1.756–1.785] → 1.767 [1.756–1.772] | 1.767 [1.756–1.775] → 1.764 [1.756–1.769] → 1.769 [1.759–1.787] |
| `nested` | 3.083 [3.072–3.088] → 3.087 [3.083–3.104] → 3.084 [3.084–3.097] | 4.181 [4.179–4.226] → 4.179 [4.178–4.202] → 4.188 [4.178–4.227] |
| `inline_box` | 1.762 [1.756–1.774] → 1.764 [1.756–1.769] → 1.756 [1.756–1.768] | 1.767 [1.756–1.799] → 1.756 [1.756–1.767] → 1.760 [1.756–1.787] |
| `strong` | 21.137 [20.782–21.237] → 21.139 [21.044–21.221] → 21.150 [20.848–21.281] | 26.579 [26.398–26.939] → 26.916 [26.757–27.151] → 26.842 [26.380–26.932] |
| `implicit_box` | 21.196 [20.857–21.246] → 21.154 [20.945–21.365] → 21.172 [20.918–21.293] | 26.260 [25.948–26.494] → 26.531 [26.388–26.610] → 26.373 [26.022–26.455] |
| `observe` | 21.220 [21.065–21.449] → 21.174 [20.920–21.254] → 21.140 [20.839–21.236] | 29.617 [29.509–29.985] → 30.022 [29.919–30.072] → 29.909 [29.715–30.009] |
| `expire` | 21.613 [21.366–21.779] → 21.673 [21.472–21.812] → 21.620 [21.342–21.703] | 30.265 [29.996–30.535] → 30.525 [30.379–30.864] → 30.393 [30.054–30.572] |
| `exclusive` | 1.771 [1.766–1.778] → 1.785 [1.766–1.813] → 1.775 [1.762–1.805] | 27.795 [27.650–28.070] → 28.081 [27.938–28.519] → 28.042 [27.677–28.206] |
| `consume` | 24.055 [23.817–24.307] → 24.106 [24.053–24.304] → 24.292 [24.075–24.435] | 35.882 [35.529–36.037] → 35.917 [35.833–36.503] → 35.927 [35.673–36.165] |
| `text_len` | 111.010 [109.636–112.393] → 111.266 [110.477–111.893] → 111.191 [110.119–112.870] | 145.748 [143.461–147.032] → 145.820 [144.916–148.100] → 145.358 [143.578–147.622] |
| `errors` | 32.395 [32.136–32.549] → 32.356 [32.245–32.650] → 32.369 [32.128–32.526] | 49.248 [48.610–49.627] → 49.476 [49.048–50.005] → 49.438 [49.208–49.777] |
| `shared_result` | 24.975 [24.702–25.131] → 24.921 [24.811–25.068] → 24.891 [24.726–25.095] | 31.513 [31.139–31.922] → 31.723 [31.590–32.128] → 31.668 [31.237–31.759] |
| `optional_record` | 1.788 [1.785–1.805] → 1.800 [1.795–1.806] → 1.796 [1.786–1.803] | 2.709 [2.692–2.721] → 2.707 [2.700–2.719] → 2.704 [2.682–2.730] |
| Saved absent success | 71.748 [71.336–72.220] → 71.795 [71.477–72.248] → 63.329 [62.586–63.960] | 90.645 [90.422–92.229] → 89.543 [88.688–89.820] → 81.405 [80.806–82.748] |
| Saved text success | 141.363 [141.161–143.923] → 142.243 [140.677–143.015] → 133.013 [131.823–134.260] | 164.586 [163.554–166.141] → 163.382 [161.641–164.256] → 151.095 [150.188–151.857] |
| Saved error | 107.166 [105.700–111.826] → 106.352 [105.663–108.314] → 104.795 [103.586–105.525] | 134.230 [131.817–135.514] → 131.004 [130.022–133.492] → 130.422 [129.329–132.240] |
| Saved false sentinel | 6.363 [6.356–6.407] → 6.375 [6.356–6.408] → 6.576 [6.565–6.595] | 9.881 [9.796–9.905] → 9.846 [9.691–9.898] → 9.855 [9.813–9.909] |
| Saved true sentinel | 6.384 [6.357–6.396] → 6.399 [6.365–6.427] → 6.617 [6.576–6.640] | 9.853 [9.763–9.867] → 9.855 [9.659–9.902] → 9.897 [9.858–9.936] |
| `fill64` | 1.659 [1.648–1.670] → 1.666 [1.659–1.670] → 1.663 [1.662–1.667] | 1.884 [1.879–1.892] → 1.883 [1.882–1.889] → 1.886 [1.883–1.889] |
| `grow64` | 2.912 [2.901–2.921] → 2.904 [2.895–2.925] → 2.907 [2.897–2.925] | 3.362 [3.354–3.374] → 3.375 [3.353–3.391] → 3.365 [3.358–3.370] |
| `scan64` | 1.157 [1.149–1.167] → 1.164 [1.157–1.173] → 1.160 [1.150–1.165] | 1.385 [1.380–1.390] → 1.385 [1.377–1.398] → 1.387 [1.376–1.394] |
| `fill4096` | 1.564 [1.555–1.575] → 1.561 [1.555–1.567] → 1.566 [1.550–1.571] | 1.776 [1.773–1.792] → 1.777 [1.769–1.796] → 1.777 [1.774–1.786] |
| `grow4096` | 1.753 [1.748–1.760] → 1.753 [1.745–1.767] → 1.751 [1.745–1.757] | 2.189 [2.181–2.192] → 2.184 [2.179–2.193] → 2.190 [2.183–2.195] |
| `scan4096` | 1.103 [1.100–1.110] → 1.108 [1.106–1.113] → 1.105 [1.101–1.110] | 1.326 [1.320–1.331] → 1.330 [1.322–1.339] → 1.332 [1.324–1.341] |
| `fill262144` | 1.565 [1.552–1.570] → 1.561 [1.548–1.568] → 1.560 [1.549–1.569] | 1.776 [1.766–1.786] → 1.769 [1.764–1.777] → 1.772 [1.763–1.780] |
| `grow262144` | 7.103 [7.089–7.130] → 7.119 [7.105–7.146] → 7.129 [7.118–7.146] | 7.575 [7.562–7.598] → 7.575 [7.554–7.624] → 7.563 [7.553–7.580] |
| `scan262144` | 1.094 [1.092–1.097] → 1.095 [1.091–1.099] → 1.092 [1.091–1.100] | 1.311 [1.309–1.317] → 1.313 [1.308–1.319] → 1.311 [1.307–1.316] |

## Change size

| Scope | Added | Changed | Removed | Net |
|---|---:|---:|---:|---:|
| Shared lowering | 48 | 53 | 73 | −25 |
| C++ emitter | 0 | 4 | 0 | 0 |
| LLVM emitter | 0 | 1 | 4 | −4 |
| **Handwritten compiler** | **48** | **58** | **77** | **−29** |
| Tests, including the native pin probe | 125 | 2 | 0 | +125 |
| Planning and documentation | 177 | 4 | 0 | +177 |
| Generator, generated sources and runtime | 0 | 0 | 0 | 0 |

Counts use the [A1–A3 convention](physical_descriptor_a1_a3.md#review) of pairing old and new lines within each zero-context hunk. Git reports 106 insertions and 135 deletions for the compiler. Across **all six slices**, the compiler is 19 lines larger than the original baseline. The new lowering operation and lookup table replace two emitter classifications and repeated split-layout tests. The saved return and aggregate copy paths shed their separate branch builders. C++ still renders three distinct operations. LLVM uses the chosen name directly. The runtime still owns allocation, pinning and destruction.
