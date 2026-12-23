# Physical descriptors A1–A3

Doc Status: planning

2026-12-17 · [Goal queue](physical_type_descriptors.md#goal-queue) · Baseline `1d534bdd1` · dev002

## What changed

**A1.** The reference is production emission for the [carrier kernels](../../../experiments/descriptor_carriers/current.phs) and [integer vector control](../../../experiments/descriptor_vector/current.phs). The earlier standalone descriptor prototypes use different representations. Their timings are separate.

**A2.** [Lowered_Declarations](../../../compiler/05_backend/lowering/declarations.php) owns a lazy cache per publication. A canonical carrier definition is the weak key. The [plan](../../../compiler/05_backend/lowering/carriers.php) retains the storage category, internal direct or aggregate name and optional native input spelling. It holds no definition, AST, presence proof or cleanup state. Plain scalars and ownership handles bypass this cache. Shared record links stop recursive layout expansion. Every consuming unit registers its own dependencies even when the layout is already available.

```php
if (!$type instanceof carrier_type_definition) return null;
$this->carriers ??= new \WeakMap();
return $this->carriers[$type] ??= new lowered_carrier_descriptor($type);
```

**A3.** Internal locals, globals, fields and [signatures](../../../compiler/05_backend/lowering/scalars.php) now share decisions for split carriers, nullable strings and the relevant aggregate dependencies. An internal `?int` crosses units as `ir_nullable_int64`. A [runtime argument](../../../compiler/05_backend/lowering/runtime_calls.php) to `strspn` needs the published `nullable_int64` wrapper. The exported host record still projects that field as `::scpp_ir::model_nullable_int64`. An internal `?byte` has no such runtime adapter. The caller still owns mutability, evaluation order, snapshots and pinning.

```php
$args[$slot] = new lowered_runtime_argument($plan->native_input, $slot_value);
```

This removes a repeated runtime argument allowlist and name slicing. The existing classifier, native return recipes, owner ancestry checks and export model remain. The descriptor does not yet select managed writes or alternative handling. There is no runtime descriptor argument, new generated specialization or per-expression plan. A future optimizer can still omit materialization where a lifetime-wide proof allows it.

## Verification

- [Permanent storage tests](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php) compare fixed layout expectations and classifier answers, distinct publications, plan retirement, a recursive `Link` with a shared edge, repeated dependencies, export projections and invalidation/recovery. [Nullable results](../../../compiler/tests/compiler_capabilities/nullable_results.phs) checks both states of a cross-file return passed to a native call. The [runner](../../../compiler/tests/compiler_capabilities/run.py) checks the direct signature and wrapper at the boundary on each backend.
- The default suite on dev002 passed 952 of 977 in 139.66 s with `ctest --preset default -j24`. All 26 compiler capability tests passed. The 25 failing names match the [saved baseline](carrier_closeout.md#8-change-measurements). This compares names only. The suite remains red, including collection, provider, style and frozen-output checks.
- All nine destinations passed 17,208 write cases each. Of 154,872 cases, 76,194 were rejected as expected in preparation and 78,678 ran successfully on each backend. Both write hashes match the [saved observations](carrier_closeout.md). Formation passed 72 stage cases and 68 executions per backend. All 714 state cases passed on both backends. All 1,150 restrictions matched at preparation.
- Local PHP lint and the focused style check passed for all 16 changed PHP files. The final PHPDoc adjustment describes the layout map of the existing union size query.

## Physical evidence

Instrumenting a separate compiler copy counted 32 carrier requests and nine constructed plans per carrier compilation on each backend. The vector control requested zero. The same canonical type can have distinct plans across publications. Incremental tests check the old generation becomes collectible.

For each pair the main generated unit and full linked executable were byte-identical, including linked symbols and cleanup code. The table counts textual optimized LLVM IR bytes and static call or invoke sites in the main unit, then linked section and file sizes in bytes. These counts include cold paths. C++ used Clang emission at `-O3` and LLVM used `opt-18 -passes='default<O3>,verify'`.

| Program | Backend | Emitted bytes | Optimized IR bytes | Call sites | .text bytes | Executable bytes |
|---|---|---|---|---|---|---|
| carriers | cpp | 37,989 | 93,272 | 272 | 413,385 | 985,840 |
| carriers | llvm | 44,452 | 58,658 | 183 | 414,601 | 992,848 |
| vector | cpp | 1,532 | 7,228 | 14 | 409,385 | 975,136 |
| vector | llvm | 3,987 | 3,793 | 10 | 409,481 | 976,888 |

## Measurement protocol

AMD Ryzen 9 5950X, Linux x86-64, PHP 8.5.12 CLI, Clang/LLVM 18.1.3, libc++, C++23, `-O3`, no debug info, function and data sections, LLD with section GC. One job pinned to CPU 7. No PCH, compiler cache or LTO. The runtime archive was reused. No filesystem cache flush. Baseline and candidate alternated order on the same host after the matrix. Each executable checked its output. LLVM modules passed the verifier. These are ordinary production builds. No optimizer visibility or ThinLTO changes were tested in this goal.

For reproduction, use the studies' production drivers and their `current.phs` inputs. SHA-256 for carriers is `7b89bc3cf810e0167e243f2dfc72847387d6e5e2a64009a7aeb3f41a69a08d92` and for vectors is `c1fc566eeca650d4131f02a395073b1479e3213863e797485a1e13e238007d61`. Each table reports baseline → candidate. Brackets give the interquartile range across runs.

## Compilation

Seven paired full rebuilds of the carrier program in ms. Each starts a new PHP process, rebuilds every application, driver and required support object, links and checks the executable. Clang frontend and backend are cumulative nested `-ftime-trace` totals. Native wall includes compiler driver overhead and link. Total sums PHP invocation and native wall, excluding the separate verifier and executable checks.

| Full build, ms | C++ | LLVM |
|---|---|---|
| PHP process | 111.1 [109.7–111.6] → 111.7 [111.2–112.9] | 111.7 [111.2–111.9] → 113.0 [112.1–114.4] |
| Clang frontend | 1,163.6 [1,156.9–1,164.1] → 1,172.3 [1,167.5–1,183.2] | 2,071.7 [2,067.2–2,076.2] → 2,072.8 [2,064.0–2,112.1] |
| LLVM optimization and code generation | 76.2 [75.7–76.2] → 76.4 [75.9–76.9] | 237.4 [236.5–238.0] → 237.0 [236.3–238.8] |
| Link | 34.9 [34.4–35.1] → 35.3 [35.0–36.2] | 35.3 [34.9–35.4] → 35.2 [34.9–35.2] |
| Native wall | 1,325.0 [1,318.5–1,325.9] → 1,335.3 [1,331.6–1,349.2] | 2,476.0 [2,472.2–2,483.7] → 2,477.9 [2,468.6–2,520.0] |
| Total | 1,434.5 [1,429.3–1,437.0] → 1,446.8 [1,442.5–1,462.1] | 2,588.4 [2,583.4–2,595.5] → 2,590.9 [2,581.0–2,634.0] |


Separate 25-pair fresh-process measurement. Preparation includes manifest and source loading. Lowering includes publication. Process wall includes startup, loading compiler code and writing output.

| PHP measurement | C++ | LLVM |
|---|---|---|
| Process wall, ms | 111.622 [110.849–112.058] → 111.174 [110.949–111.798] | 111.501 [110.817–112.162] → 111.540 [110.957–111.834] |
| Preparation, ms | 6.687 [6.617–6.735] → 6.659 [6.619–6.718] | 6.672 [6.626–6.719] → 6.650 [6.608–6.738] |
| Lowering, ms | 2.981 [2.970–3.003] → 2.995 [2.978–3.012] | 2.915 [2.896–2.937] → 2.955 [2.923–2.975] |
| Emission, ms | 1.308 [1.296–1.320] → 1.290 [1.284–1.297] | 1.355 [1.342–1.369] → 1.320 [1.309–1.335] |
| Process peak, B | 22,314,032 → 22,313,368 | 22,365,496 → 22,364,832 |
| Additional backend peak, B | 507,624 → 505,296 | 535,648 → 533,320 |

### Incremental C++ builds

Two files with a caller and a record declaration. Alternate a local literal, change a sibling field between `?int` and `?byte`, then repeat unchanged. Three sessions with six measured cycles each after startup. Reuse an object only when its emitted source hash matches. Check the executable after every step. Total includes resident PHP and native wall including manifest and hash checks. The no-change run skips compiler and linker invocation. This measures the C++ incremental driver only.

| Edit | Emitted units / rebuilt objects | PHP, ms | Clang frontend, ms | LLVM backend, ms | Link, ms | Native wall, ms | Total, ms |
|---|---|---|---|---|---|---|---|
| local | 1 / 1 | 1.841 → 1.813 | 39.45 → 39.69 | 2.79 → 2.81 | 34.18 → 34.03 | 94.12 → 94.51 | 95.88 [94.96–97.63] → 96.22 [95.36–98.61] |
| layout | 2 / 1 | 1.719 → 1.723 | 39.50 → 39.38 | 2.80 → 2.79 | 34.03 → 33.67 | 94.43 → 94.19 | 96.14 [95.17–98.36] → 95.90 [94.61–97.46] |
| warm | 0 / 0 | 0.631 → 0.647 | 0.000 → 0.000 | 0.000 → 0.000 | 0.000 → 0.000 | 0.133 → 0.136 | 0.762 [0.724–0.799] → 0.781 [0.718–0.826] |

A separate resident probe edited the used field itself, with 9 sessions of 40 measured cycles per revision. Counts below are medians after the first cycle.

| Edit | Prepared | Emitted | PHP, ms | Resident PHP usage, B |
|---|---|---|---|---|
| local | 1 → 1 | 1 → 1 | 0.947 [0.934–0.958] → 0.946 [0.936–0.957] | 21,898,444 → 21,900,832 |
| layout | 1 → 1 | 2 → 2 | 0.911 [0.901–0.923] → 0.908 [0.899–0.918] | 21,905,956 → 21,908,344 |
| warm | 0 → 0 | 0 → 0 | 0.417 [0.412–0.423] → 0.416 [0.411–0.421] | 21,905,860 → 21,908,248 |

### Repeated lowering and retained memory

In a separate diagnostic pass while the native matrix was active, seven alternating process pairs prepared each fixture once. They created 13 fresh lowering publications from the same prepared program, discarding the first two iterations. This isolates lowering from parsing and native builds. Retained bytes measure PHP heap growth from just before publication to immediately after finish, while the units and publication are live. They exclude one-time initialization after warmup. Treat small time differences under concurrent load cautiously.

| Prepared fixture | Lowering, ms | Retained during lowering, B |
|---|---|---|
| carriers | 2.433 [2.409–2.462] → 2.420 [2.401–2.443] | 227,232 → 225,464 |
| carrier_value_arguments | 11.123 [10.989–11.237] → 11.181 [11.059–11.271] | 926,928 → 924,208 |
| generalized_results | 8.409 [8.317–8.514] → 8.405 [8.313–8.505] | 985,160 → 981,352 |
| managed_field_writes | 7.495 [7.436–7.569] → 7.487 [7.448–7.521] | 711,176 → 711,704 |
| nullable_results | 4.660 [4.616–4.718] → 4.605 [4.552–4.677] | 531,776 → 528,440 |
| owner_collection_storage | 3.866 [3.825–3.956] → 3.831 [3.807–3.931] | 363,568 → 363,568 |
| owner_construction | 11.674 [11.450–12.105] → 11.683 [11.503–11.974] | 1,265,664 → 1,265,664 |
| record_references | 2.295 [2.270–2.319] → 2.312 [2.289–2.350] | 221,728 → 221,728 |
| value_storage | 8.461 [8.355–8.533] → 8.335 [8.216–8.581] | 1,280,952 → 1,274,328 |

Across these fixtures the largest median increase was 528 B for managed field writes. The largest decrease was 6,624 B for value storage. The before and after timing intervals overlap in all nine rows. The eight permanent fixtures also produced byte-identical complete output directories on both backends, covering 13 C++ and 20 LLVM-side files including native bindings. These include managed collection elements, escaping owners, reference aliases, nullable failure and cleanup paths. The executable tests check visible traces, including `FDS` on a later argument failure and `UTS` on return-finalizer failure.

## Execution

Thirteen paired rounds per workload and backend, 1,300 timed samples. Carrier times are ns per invocation over 256 passes through 1,024 deterministic inputs. Vector times are ns per element, four warmups and `max(4, floor(2000000 / size))` passes. The vector control includes reserved append, growth and checked scan.

Allocation columns count direct linker-wrapped calls to scalar, array and aligned C++ allocation operators for a separate pass over 1,024 inputs after warmup. Corresponding delete counts matched in every row, before and after. This excludes allocations hidden in shared libraries. Vector allocations were not instrumented.

| Kernel | C++ | LLVM | New calls C++ / LLVM |
|---|---|---|---|
| `nullable` | 1.093 [1.087–1.110] → 1.087 [1.087–1.089] | 1.087 [1.087–1.107] → 1.105 [1.087–1.109] | 0 / 0 |
| `success` | 20.138 [20.098–20.196] → 20.208 [20.096–20.331] | 35.650 [35.584–35.839] → 35.761 [35.524–35.907] | 1024 / 2048 |
| `fallback` | 1.115 [1.104–1.747] → 1.759 [1.753–1.769] | 1.974 [1.973–1.988] → 1.974 [1.374–1.991] | 0 / 0 |
| `sentinel` | 1.756 [1.746–1.756] → 1.756 [1.747–1.774] | 1.766 [1.756–1.769] → 1.763 [1.756–1.768] | 0 / 0 |
| `nested` | 3.083 [3.066–3.101] → 3.082 [3.067–3.086] | 4.188 [4.179–4.209] → 4.181 [4.179–4.187] | 0 / 0 |
| `inline_box` | 1.756 [1.747–1.756] → 1.759 [1.756–1.766] | 1.756 [1.755–1.766] → 1.766 [1.753–1.769] | 0 / 0 |
| `strong` | 21.155 [21.052–21.204] → 21.122 [20.961–21.149] | 26.770 [26.504–26.880] → 26.606 [26.514–26.890] | 2048 / 2048 |
| `implicit_box` | 21.183 [20.981–21.270] → 21.175 [20.992–21.200] | 26.413 [26.028–26.437] → 26.414 [26.016–26.503] | 2048 / 2048 |
| `observe` | 21.142 [21.035–21.148] → 21.148 [20.959–21.178] | 29.897 [29.553–29.995] → 29.942 [29.506–30.045] | 2048 / 2048 |
| `expire` | 21.580 [21.442–21.650] → 21.600 [21.408–21.704] | 30.228 [30.042–30.513] → 30.360 [29.942–30.406] | 2048 / 2048 |
| `exclusive` | 1.756 [1.756–1.775] → 1.768 [1.766–1.769] | 27.854 [27.583–27.931] → 27.972 [27.515–28.132] | 0 / 2048 |
| `consume` | 24.028 [23.943–24.195] → 24.047 [23.715–24.144] | 35.666 [35.516–35.988] → 35.857 [35.464–35.938] | 2048 / 2048 |
| `text_len` | 110.282 [108.981–110.705] → 109.417 [108.511–109.814] | 144.563 [142.577–146.273] → 144.599 [143.252–145.436] | 8220 / 10686 |
| `errors` | 32.152 [31.958–32.278] → 32.006 [31.851–32.196] | 48.926 [48.759–48.974] → 49.015 [48.938–49.587] | 1226 / 2250 |
| `shared_result` | 24.740 [24.622–24.912] → 24.850 [24.493–24.965] | 31.371 [31.234–31.641] → 31.560 [31.402–31.798] | 2048 / 2048 |
| `optional_record` | 1.769 [1.756–1.789] → 1.775 [1.766–1.776] | 2.679 [2.675–2.692] → 2.677 [2.675–2.693] | 0 / 0 |
| `fill64` | 1.665 [1.659–1.680] → 1.672 [1.648–1.688] | 1.887 [1.885–1.898] → 1.892 [1.889–1.896] | — |
| `grow64` | 2.883 [2.875–2.889] → 2.892 [2.885–2.907] | 3.351 [3.348–3.368] → 3.373 [3.364–3.379] | — |
| `scan64` | 1.147 [1.144–1.151] → 1.148 [1.145–1.151] | 1.375 [1.373–1.380] → 1.376 [1.372–1.385] | — |
| `fill4096` | 1.557 [1.548–1.563] → 1.560 [1.550–1.565] | 1.772 [1.767–1.774] → 1.774 [1.769–1.780] | — |
| `grow4096` | 1.740 [1.737–1.757] → 1.752 [1.742–1.753] | 2.182 [2.176–2.197] → 2.176 [2.174–2.198] | — |
| `scan4096` | 1.107 [1.099–1.112] → 1.101 [1.098–1.102] | 1.320 [1.313–1.330] → 1.327 [1.316–1.336] | — |
| `fill262144` | 1.555 [1.543–1.560] → 1.550 [1.543–1.557] | 1.777 [1.768–1.781] → 1.769 [1.755–1.773] | — |
| `grow262144` | 7.113 [7.104–7.129] → 7.116 [7.079–7.126] | 7.544 [7.507–7.563] → 7.542 [7.499–7.574] | — |
| `scan262144` | 1.092 [1.086–1.097] → 1.090 [1.089–1.099] | 1.313 [1.307–1.317] → 1.311 [1.306–1.314] | — |

## Review

**Compilation stayed close to baseline.** The first C++ full build moved by +0.86%, mainly in the native frontend on identical input. Seven more alternating pairs starting in the opposite order gave 1,442.70 → 1,437.57 ms (−0.36%). The repeat measured PHP 110.68 → 111.09 ms, Clang frontend 1,166.27 → 1,165.25 ms, LLVM backend 76.25 → 76.00 ms, link 35.31 → 34.12 ms and native wall 1,331.37 → 1,326.30 ms. LLVM full build time changed by +0.10% in the main run. Neither incremental rebuild scope nor preparation counts increased. Resident PHP usage rose 2,388 B, while fresh-process peaks fell 664 B. The first carrier lowering retained 444,496 → 444,232 B with LLVM selected.

**Execution showed no reproducible regression.** The median of the 25 workload percentage changes was +0.06% for C++ and +0.09% for LLVM. The conspicuous C++ `fallback` row had two clusters near 1.1 and 1.8 ns in both builds. A repeat with 80 alternating pairs gave 1.760 → 1.765 ns. Another 80 pairs ran the baseline against itself and gave 1.775 → 1.775 ns. Both control arms had samples in both clusters. The original median difference does not establish a code change. The two binaries have identical bytes.

**What remains.** This step centralizes decisions without changing the instructions that execute them. The existing allocation gap on successful `result<int>` remains one allocation per call in C++ versus two in LLVM for this driver. Standalone signature queries outside ordinary publication can still use isolated contexts. Future work should justify each additional descriptor field by removing a repeated decision and measuring the cost. A4 has not started.

| Scope | Added | Changed | Removed | Net |
|---|---|---|---|---|
| Handwritten compiler | 61 | 54 | 13 | +48 |
| Permanent tests | 53 | 3 | 0 | +53 |
| Planning including this report | 163 | 4 | 0 | +163 |
| Generator, generated PHP, emitters and runtime | 0 | 0 | 0 | 0 |

Counts pair old and new lines within each zero-context diff hunk as changed. Remaining lines count as added or removed. The planning commit precedes this comparison. The compiler grows in this first step. Reassess after moving the managed write decisions before extending the cache to more families.
