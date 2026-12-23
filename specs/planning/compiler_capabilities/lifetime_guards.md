# Lifetime guards and LLVM visibility

Doc Status: planning

Baseline [IS1–IS6](inactive_storage.md) at `8dce0cbce`. The measurements below use the PHP compiler on dev002. Source admission, published ABI and canonical storage stay fixed.

## Decisions and evidence

| Slice | Outcome |
|---|---|
| LG1 | Count field operations before optimization and inspect optimized functions separately. The test corpus includes successful and throwing construction, deferred locals, joins, nested records, carrier reuse, native arguments and returns. |
| LG2–3 | [Shared lowering](../../../compiler/05_backend/lowering/record_values.php) distinguishes construction in fresh storage, replacement of live storage and conditional transfer. [C++](../../../compiler/05_backend/native/inactive_field.hpp) uses placement construction for fresh values and move assignment for live ones. A throwing conditional copy still stages before replacing. |
| LG4 | The present arm of [nullable retirement](../../../compiler/05_backend/lowering/optional_records.php) can finish live fields directly. A false discriminator alone cannot prove vacancy during rollback or after transfer. [LLVM control flow](../../../compiler/05_backend/emit_llvm/control.php) tracks direct local projections from reservation through straight-line completion. Unwind uses the state before acquisition. Joins, opaque calls and untracked operations discard that evidence. Nested or aliased fields keep their checks. |
| LG5 | Linking Clang-produced slot bodies into the unqualified LLVM test module left incompatible target attributes. Matching features experimentally exposed bodies, but required a target assumption. The [ownership index](../../../compiler/05_backend/emit_llvm/owners.php) publishes fixed ABI bodies. Provider-specific constructors depend on the selected module headers. Keep that index unchanged and reuse per-unit binding selection and deterministic adapter assembly. |
| LG6 | [LLVM](../../../compiler/05_backend/emit_llvm/fields.php) emits the flag address and stores, with internal conditional helpers visible to the normal optimizer. No extra Clang invocation, target override, import profile or forced inline attribute. A heap aggregate zero store reserves the slots. It does not construct provider objects. Native code still owns placement, staged copying, replacement and destruction. |
| LG7 | Retain physical guards. The second constructor can fail before record or carrier completion. A caller can also own cleanup for a callee that partially initialized its output. Neither record completion nor payload presence represents the constructed prefix. No smaller general layout was proved safe. |
| LG8 | Repeat the matrices, live-object checks, incremental revisions and native benchmarks below. |

### Guard counts

Both revisions used the same [extended fixture](../../../compiler/tests/compiler_capabilities/inactive_storage/main.phs). Static call sites include landing pads and internal layout routines. LLVM before optimization went from 39 reserve calls to zero. Calls to conditional drop, reset, copy and move went from 154 + 5 + 12 + 12 = 183 to 141 + 0 + 6 + 11 = 158. Raw placement and unconditional release still do real work.

| Entry | Old LLVM calls to wrappers that check state | New LLVM live-byte loads | C++ live-byte loads before → after |
|---|---:|---:|---:|
| Unused | 1 | 0 | 0 → 0 |
| Construct | 2 | 1 | 1 → 1 |
| Deferred assignment | 5 | 4 | 4 → 4 |
| Copy | 4 | 2 | 2 → 2 |
| Argument | 4 | 2 | 2 → 2 |
| Factory | 2 | 1 | 1 → 1 |
| Pair | 4 | 0 | 1 → 1 |
| Carrier cycles | 44 | 50 | 36 → 25 |
| Snapshots | 19 | 26 | 6 → 5 |

Clang 18 C++ at `-O2` and LLVM `opt-18 -passes='default<O2>'`. The old LLVM functions hide checks behind calls. New LLVM functions have zero calls to conditional wrappers in these bodies. The table counts static sites, including duplicated paths, without implying dynamic guard savings. Carrier cycles still have 60 conditional branches in LLVM compared with 36 in C++. In a preliminary LLVM experiment on the same nine workloads, forcing conditional bodies out of line took 113.31 ns for cycles versus 104.56 ns with forced inlining and 122.99 ns on the baseline. The two-build trial also showed backend cost rising from 47.86 to 62.52 ms between outlined and inlined variants. The final measurements use ordinary optimizer heuristics.

### Physical layout

Clang folded C++ sizeof and alignof queries and LLVM constant element and padding offsets on both revisions. All nine layouts agreed in all four outputs. Each has 8-byte alignment.

| Type | Bytes |
|---|---:|
| Single reader holder, guarded native temporary | 16 each |
| Reader plus integer, enclosing record, nullable holder | 24 each |
| Two readers, both boolean-sentinel holder results | 32 each |
| Exception-bearing holder result | 40 |

The native reader remains 8 bytes. The field stores its flag at offset 8 with seven bytes of tail padding. The measurement supports removing redundant work at use sites. It gives no evidence that one general-purpose slot can omit all completion state.

### Verification

The 3,427 observations matched the baseline byte for byte. Of 75 candidate profiles, 62 emit plain fields, 22 direct optional parameter clears, 57 each for nullable holder formation, clearing, take and each of the three results, and 56 for refill. The [five existing plain-field lowering stops](inactive_storage.md#regression-and-code-review) remain. The other 2,752 observations cover fields, replacement, control and classes.

All 99 ordinary and 33 carrier checks in the expanded provider build ran successfully on both backends. This native run caught an intermediate LLVM field-index error. Field address and initializer argument now derive from one index in [the layout emitter](../../../compiler/05_backend/emit_llvm/unit.php). The JSON module regression checks two separate indices and verifies that a failed second start drops exactly the first reader before earlier document fields.

[Permanent tests](../../../compiler/tests/compiler_capabilities/inactive_storage/run.sh) passed at `-O0` and `-O2` with C++ ASan/UBSan and ASan on emitted LLVM. Each level checked 17 entries × 3 injection settings × 2 backends. The two new paths reach the same write with and without a previous value. The aligned, non-defaultable mock checks failed acquisition, replacement and retirement. [Resident builds](../../../compiler/tests/compiler_capabilities/inactive_storage/revisions.php) changed a reader to an inert document, removed the declaration and restored it. Both backends matched fresh artifacts, retained valid outputs across failure and prepared no bodies on no-op. The grouped probe uses PHS.

Root default suite with JSON enabled on dev002, `ctest --preset default -j24`, 962/990 passed. The same 28 names failed on IS1–IS6. Normalized style reports matched at 376 existing findings. Storage, nested hash fields and JSON module checks also passed in a separate serial run.

## Performance

Dev002, Clang 18, libc++ C++23, `-O2 -g0`, one job, mold, no LTO, PCH or compile cache. Reused native runtime and JSON archives, support archive and driver object. Six alternating builds per variant, including PHP invocation, each emitted translation unit, entry symbol rename, native link and executable checks. Independent medians in ms except bytes. The optimizer is nested in backend time. Clang frontend includes native bindings for LLVM. PHP wall includes loading and output. Compiler peak reports PHP process bytes.

| Extended fixture | C++ IS6 | C++ LG | LLVM IS6 | LLVM LG |
|---|---:|---:|---:|---:|
| Lower and emit | 4.98 | 5.06 | 5.23 | 5.22 |
| PHP peak bytes | 22,976,504 | 22,982,296 | 23,128,552 | 23,143,832 |
| Output bytes | 46,352 | 46,534 | 67,125 | 66,091 |
| PHP wall | 115.97 | 117.47 | 117.29 | 116.79 |
| Clang frontend | 314.71 | 314.80 | 50.65 | 49.97 |
| Backend | 81.66 | 79.40 | 49.62 | 66.09 |
| Optimizer | 40.30 | 39.50 | 21.61 | 29.00 |
| Link | 35.82 | 32.94 | 37.08 | 34.10 |
| Native wall | 471.99 | 466.30 | 191.69 | 202.91 |
| Overall wall | 585.31 | 587.52 | 308.16 | 319.06 |
| Executable bytes | 1,434,640 | 1,434,480 | 1,459,864 | 1,460,688 |

The smaller seven-entry IS fixture gave C++ wall 251.64 → 242.13 ms and LLVM 262.27 → 263.52 ms. LLVM output fell from 11,279 to 9,381 bytes. On the extended fixture LLVM backend work increased by 16.47 ms and overall wall by 3.5%. The main remaining cost is the number of conditional paths exposed to optimization.

### Execution

Median ns per call, 19 alternating trials pinned to CPU 6, 500,000 calls per timed entry. The driver checks the accumulated return values. Native archives are unchanged and these builds have no instrumentation.

| Entry | C++ IS6 | C++ LG | LLVM IS6 | LLVM LG |
|---|---:|---:|---:|---:|
| Unused | 1.11 | 1.11 | 3.19 | 1.11 |
| Construct | 12.11 | 12.53 | 14.07 | 12.54 |
| Deferred assignment | 14.54 | 14.75 | 18.26 | 15.40 |
| Copy | 14.54 | 14.75 | 18.94 | 15.42 |
| Argument | 14.55 | 14.74 | 18.90 | 15.16 |
| Factory | 12.33 | 12.55 | 14.30 | 12.53 |
| Pair | 23.56 | 23.78 | 27.25 | 24.22 |
| Carrier cycles | 93.10 | 90.46 | 124.58 | 103.38 |
| Snapshots | 53.44 | 54.10 | 71.08 | 63.88 |

A second 25-trial run confirmed LLVM cycles at 124.22 → 102.74 ns and snapshots at 70.37 → 63.73 ns. C++ cycles improved from 93.23 to 90.54 ns, while construction moved from 12.04 to 12.50 ns and snapshots from 53.42 to 54.04 ns. The smaller fixture showed essentially unchanged C++ timing. The extended C++ regressions are repeatable in these binaries and warrant checking code placement before generalizing. Repeat-run median RSS was 3,072 KiB except for candidate C++ at 3,328 KiB. Three batches of ten warm preparation samples gave median storage 6.687 → 6.712 ms and generic records 13.551 → 13.627 ms with unchanged preparation peaks.

## Review

Handwritten compiler lines added / changed / removed were 170 / 47 / 55, tests 75 / 12 / 0. No generator or generated source changes. Counts pair overlapping lines in per-file replacement hunks. The net 115 compiler lines buy explicit lifetime evidence and visible LLVM operations. Next investigate repeated conditional cleanup on cold unwind paths and calls that only borrow a payload. Preserve the unknown-state fallback until the effect contract proves the guard unchanged.

```php
if ($live === false) return '';
if ($live === null) return "  call void @scpp_{$local->receiver->type}_slot_drop(ptr %$local->name)\n";
```

Known live cleanup falls through to the ordinary native destructor.
