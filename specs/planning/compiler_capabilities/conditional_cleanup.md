# Cleanup across calls and exceptional control flow

Doc Status: planning

Baseline [LG1–LG8](lifetime_guards.md), commit `2d19adb1a`. The compiler keeps the existing source contract, physical layouts, native ABI and runtime. All comparisons use identical input programs on both revisions.

## Decisions

| Slice | Result |
|---|---|
| CL1 | Compare static cleanup sites and optimized code for the 17-entry lifetime fixture and the expanded 33-provider publication. Include cold cleanup blocks in the count. Measure execution separately. |
| CL2–3 | [Standalone native construction](../../../compiler/05_backend/lowering/native_values.php) and fields now share [failure evidence](../../../compiler/05_backend/lowering/record_values.php). Default and copy use the published fallibility flags. Move construction uses the binding's existing nonthrowing guarantee. Factories, arbitrary native operations and unpublished storage types keep their old conservative paths. No inference from a function name. |
| CL4 | [LLVM](../../../compiler/05_backend/emit_llvm/control.php) records local paths by root and projection index. A synchronous direct call invalidates the root of any supplied place and output before forming its exception edge. Unrelated private locals retain their state. Unknown operations and indirect calls discard the proof. A typed copy or move reads a live payload and leaves its source alive. |
| CL5 | Intersect forward predecessor states including fallthrough. A disagreement, missing evidence, loop header or handler entry forces a physical check. Only functions with guarded layouts scan ahead for back edges. Repeated projections reuse the same local path. |
| CL6 | [Carrier transfer](../../../compiler/05_backend/lowering/optional_records.php) propagates a fresh destination into member construction. Moving from a payload may clear presence and leave a live moved-from object. Its destructor still runs. Clearing a discriminator by itself never proves the slot vacant. |
| CL7 | [Share identical cleanup-only landing pads](../../../compiler/05_backend/emit_llvm/cleanup.php) within a function. Reuse requires the exact emitted releases with the same operands, order and guard decisions. Keep each normal successor independent. Handlers and async failure destinations remain separate. |
| CL8 | Remove the former move-construction argument spelling in both emitters. [Grouped tests](../../../compiler/tests/compiler_capabilities/inactive_storage/) cover successful and failed acquisition, moving, cleanup, calls, branches and loops. |

Two relevant excerpts from the emitter follow.

```php
$this->expose($step->result);
foreach ($step->arguments as $arg) {
    if ($arg instanceof scalar_place) $this->expose($arg->name);
}
```

```php
if (isset($this->resume_pads[$drops])) {
    $pad = $this->resume_pads[$drops];
    return $prefix . "invoke $invocation to label %$edge.ok unwind label %$pad\n$edge.ok:\n";
}
```

## Cleanup counts

The baseline lifetime input is the LG fixture, including the two conditional assignment controls. The new regression entries are excluded from timing and static comparisons. Counts below describe sites in the emitted module. A call shared by multiple exits appears once. The number of destructors executed for any particular lifetime must stay unchanged.

| Lifetime module | LG | CL1–6 | CL with exact reuse |
|---|---:|---:|---:|
| Unoptimized invoke sites | 50 | 41 | 41 |
| Unoptimized unwind landing pads | 50 | 41 | 38 |
| Drop calls in those pads | 129 | 87 | 77 |
| Conditional field drops in those pads | 71 | 33 | 32 |
| Conditional field drops throughout | 141 | 86 | 85 |
| Optimized landing pads | 42 | 32 | 30 |
| Optimized drop calls | 186 | 147 | 141 |
| Optimized byte loads | 119 | 72 | 72 |
| Optimized conditional branches | 135 | 88 | 88 |

For the optimized entries, classify blocks reachable from function entry without following unwind edges separately from blocks reachable only from landing pads. The selected functions have no byte loads in blocks shared by both sets. Counts include loop unrolling by LLVM 18 at `default<O2>`.

| Entry | Normal byte loads LG → CL | Unwind-only loads LG → CL |
|---|---:|---:|
| Snapshots | 6 → 0 | 20 → 0 |
| Carrier cycles | 38 → 34 | 12 → 6 |
| Conditional assignment | 5 → 4 | 4 → 3 |
| Deferred assignment | 2 → 1 | 2 → 1 |
| Constructor and factory, each | 0 → 0 | 1 → 1 |
| Copy and argument, each | 1 → 1 | 1 → 1 |
| Two-reader construction | 0 → 0 | 0 → 0 |

In snapshots, seven provider copies and one move previously used the unrestricted runtime call path. The eight redundant exception edges disappear. The remaining four authored invocations retain cleanup. Passing a writable record to a call that clears a nested optional still requires a conditional drop.

### CL7 experiment on dev002

| Expanded provider module | LG | CL1–6 | Shared suffix trial | Exact reuse |
|---|---:|---:|---:|---:|
| LLVM module bytes | 2,408,566 | 2,216,194 | 2,082,623 | 2,030,150 |
| Unoptimized landing pads | 3,157 | 2,665 | — | 1,988 |
| Drop calls in pads | 9,398 | 8,274 | — | 5,863 |
| Conditional field drops in pads | 99 | 46 | — | 44 |
| Optimized drop calls throughout | — | 6,755 | 6,099 | 5,690 |
| Object text bytes | — | 285,750 | 283,521 | 280,659 |

The temporary suffix experiment merged common trailing sequences of two or more simple drop calls, carrying the exception through a phi. Six alternating Clang 18 compilations per arm on CPU 6 at `-O2 -g0` gave median LLVM translation-unit wall 1,538.58 → 1,517.34 ms. Exact pad reuse in a separate six-pair run gave 1,533.91 → 1,429.03 ms. In that run backend time fell from 1,456.76 to 1,357.08 ms, including optimizer time of 494.16 → 467.33 ms. The smaller lifetime suffix experiment left object text at 6,998 bytes and translation-unit wall at 66.21 → 66.98 ms over 16 pairs. These are isolated compiler measurements. The compiler uses exact reuse.

## Regression evidence

The 3,427 eligibility and comparison observations matched the previous results byte for byte, including existing negative cases. The expanded publication built and ran 99 ordinary holder checks and 33 carrier checks on both backends. LLVM bindings fell from 202 to 168 C-linkage definitions in that fixture. The 24-entry grouped lifetime probe ran each entry normally and with failure injected on the first or second reader construction, on both backends at both `-O0` and `-O2` (288 invocations). Native test units used ASan and UBSan, generated LLVM used ASan, and runtime archives were reused. The over-aligned mock and resident versus fresh publication checks also passed. Normalized style reports matched the 376 existing findings.

Two existing tests encoded separate releases per throwing edge. The [callback test](../../../compiler/tests/lowered_ir_collections.py) now checks that both invocations share a destination and that the exceptional and normal exits each release the snapshot once. The [structured example](../../../compiler/tests/fixtures/lowered_ir/structured/loops.ll) was regenerated and verified. Both tests retain their native execution assertions.

## Compilation measurements

Dev002, Clang 18, C++23 libc++, `-O2 -g0`, one job, mold, no LTO, PCH or compile cache. Reused the built support and runtime archives. The lifetime driver object was prebuilt, and the provider program used its own entry. Timings are independent medians of alternating builds. Every pair of builds emitted both backends, compiled all emitted translation units, linked and checked the executables. Measurements in ms unless bytes are indicated. Frontend and backend are cumulative Clang trace times, with optimizer time included in backend time. Native wall includes driver work. Overall wall includes the PHP process. Checks and execution samples follow linking and are excluded from build wall.

### Expanded publication with 33 providers, four builds per variant

| Metric | C++ LG | C++ CL | LLVM LG | LLVM CL |
|---|---:|---:|---:|---:|
| Lower and emit | 121.45 | 119.98 | 138.31 | 134.64 |
| PHP process peak bytes | 52,108,304 | 51,907,992 | 55,479,352 | 54,517,544 |
| Emitted bytes | 898,065 | 896,293 | 2,459,826 | 2,075,392 |
| PHP wall | 411.60 | 412.62 | 434.09 | 427.62 |
| Clang frontend | 780.35 | 796.03 | 203.49 | 207.14 |
| Backend | 1,855.38 | 1,878.01 | 1,722.72 | 1,476.24 |
| Optimizer | 916.35 | 938.03 | 583.51 | 522.46 |
| Link | 45.19 | 46.23 | 46.76 | 40.88 |
| Native wall | 2,761.03 | 2,801.62 | 2,114.16 | 1,858.62 |
| Overall wall | 3,172.71 | 3,214.24 | 2,547.91 | 2,281.60 |
| Executable bytes | 2,275,904 | 2,275,904 | 2,287,512 | 2,275,280 |

LLVM overall wall fell 10.5% and emitted bytes fell 15.6%. C++ overall wall rose 1.3%. These results apply to the generated provider workload with many opportunities for cleanup reuse.

### Lifetime fixture, six builds per variant

| Metric | C++ LG | C++ CL | LLVM LG | LLVM CL |
|---|---:|---:|---:|---:|
| Lower and emit | 5.01 | 5.00 | 5.35 | 5.36 |
| PHP process peak bytes | 22,982,296 | 22,984,512 | 23,143,832 | 23,149,216 |
| Emitted bytes | 46,534 | 46,516 | 66,091 | 60,588 |
| PHP wall | 122.73 | 115.95 | 118.40 | 119.62 |
| Clang frontend | 314.33 | 316.68 | 49.84 | 50.27 |
| Backend | 80.01 | 80.20 | 65.71 | 55.94 |
| Optimizer | 39.74 | 39.99 | 28.86 | 24.41 |
| Link | 36.98 | 35.66 | 36.51 | 33.16 |
| Native wall | 467.85 | 473.68 | 203.42 | 195.82 |
| Overall wall | 590.58 | 591.75 | 322.91 | 317.25 |
| Executable bytes | 1,434,480 | 1,434,480 | 1,460,688 | 1,459,520 |

On the smaller seven-entry control, LLVM overall wall was 262.48 → 263.45 ms and C++ was 241.45 → 233.32 ms. Three batches of ten warm preparation samples gave storage 6.688 → 6.699 ms and generic records 13.613 → 13.584 ms with unchanged preparation peaks.

## Execution

Median ns per call for 19 alternating trials pinned to CPU 6. Each entry ran 500,000 times per trial with a checked sum, without sanitizers or constructor interception.

| Entry | C++ LG | C++ CL | LLVM LG | LLVM CL |
|---|---:|---:|---:|---:|
| Unused | 1.16 | 1.11 | 1.11 | 1.11 |
| Construction | 12.52 | 12.51 | 12.51 | 12.95 |
| Deferred assignment | 14.74 | 14.76 | 15.38 | 15.61 |
| Copy | 14.73 | 14.73 | 15.38 | 15.37 |
| Argument | 14.74 | 14.73 | 15.16 | 15.60 |
| Factory | 12.53 | 12.52 | 12.52 | 12.96 |
| Pair | 23.74 | 23.74 | 24.16 | 24.60 |
| Carrier cycles | 90.48 | 91.54 | 102.52 | 102.78 |
| Snapshots | 54.01 | 54.05 | 63.85 | 64.32 |

A 25-trial repeat confirmed small LLVM regressions for construction (12.50 → 12.92 ns) and factory returns (12.51 → 12.96 ns). Their disassemblies were identical after removing instruction addresses, symbol addresses and padding. The functions moved in the binary. Code placement is a possible explanation, without a causal measurement. The smaller control gave construction 12.77 → 12.78 ns and factory 12.82 → 12.80 ns. Repeat median RSS was 3,072 KiB in both LLVM binaries and 3,328 → 3,072 KiB for C++.

The benefit here is smaller IR and less compilation work on cleanup-heavy inputs. Fewer static releases do not imply fewer executed destructors or a general runtime speedup.

### Exceptional control flow

The new regression entries were timed separately with both compiler revisions on dev002. Medians are ns per call across 13 alternating trials of 10,000 calls per entry on CPU 6 with checked sums.

| Entry | C++ LG | C++ CL | LLVM LG | LLVM CL |
|---|---:|---:|---:|---:|
| repeatedExit | 16.57 | 16.76 | 17.47 | 16.97 |
| repeatedThrow | 6,953.97 | 6,939.53 | 7,011.55 | 7,009.13 |
| unwindCopy | 5,416.55 | 5,443.50 | 7,031.63 | 7,036.60 |

Both throw paths stayed within 0.5% of baseline. The LLVM cost difference from C++ on unwindCopy remains.

## Final regression review

The final dev002 run of `ctest --preset default -j24` passed 962 of 990 tests. The 28 failing names matched the LG baseline. The structured LLVM fixture and callback assertions now check the shared cleanup shape. All four focused regressions passed in isolation. No source permissions, physical layouts, runtime or native ABI changed.
