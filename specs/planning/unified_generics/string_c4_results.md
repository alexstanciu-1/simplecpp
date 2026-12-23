# C4 — Checked byte range comparison

Doc Status: planning

[Audit](string_c4_audit.md) · [Contract](../../buffer_storage.md#checked-range-comparison) · [C3 results](string_c3_results.md). Reference checkout cbfad15fb. The public string implementation, SDK roles, inline storage policy, buffer sizes and build defaults are unchanged.

## Implementation

- C4.1 The buffer method binds two readonly references of exactly the same type. Preparation checks the numeric family, integer domain, unsignedness and eight value bits. A generic Element or Integer alone cannot request this operation. Lowering verifies the corresponding physical u8 slot.
- C4.2 The existing range operation carries an optional comparison result. Both paths reuse ordered argument acquisition. Both headers are observed after argument effects. C++ compares readonly live regions and LLVM shares header decoding, bounds checks, failure edges and address calculation with range transfer. Both validate before pointer arithmetic, skip the data access for zero length and normalize the comparison using the existing scalar sign operation.
- C4.3 The [private string](../../../runtime_next/string/src/storage.phs) chooses the shorter logical length, excluding the terminator, and breaks ties by length. Embedded zeros participate. No extra conversion or SDK adapter.
- C4.4 Grouped [range fixture](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/buffer_range/main.phs), [differential checks](../../../runtime_next/string/tests/client.cpp), [allocation failure](../../../runtime_next/string/tests/fail.cpp), incremental edits, sanitizer and benchmark measurements below.

## Measurements

dev002, Clang 18, libc++, -O2, CPU 6, no LTO. Separate C3 and C4 archives with the same driver. Timings are median ns/operation from nine samples after warmup, rotating execution order. Both strings are built before timing. The native reference is std::string. [Prefix driver](../../../runtime_next/string/tests/prefix.cpp) uses size/prefix labels, where size+1 denotes an extra zero on the right after an equal prefix.

| Input | Native | C3 C++ | C4 C++ | C3 LLVM | C4 LLVM |
|---|---:|---:|---:|---:|---:|
| Empty, equal | 3.33 | 1.54 | 1.77 | 1.98 | 1.76 |
| 4 equal | 3.08 | 3.36 | 3.75 | 4.41 | 3.97 |
| 8 equal | 3.09 | 5.55 | 3.76 | 7.07 | 3.96 |
| 22 equal | 3.10 | 13.77 | 3.76 | 16.31 | 3.98 |
| 23 equal | 3.08 | 14.48 | 3.77 | 16.96 | 3.96 |
| 128 equal | 3.29 | 75.98 | 4.27 | 90.91 | 4.39 |
| 4096, mismatch at 0 | 3.08 | 1.55 | 3.98 | 2.20 | 3.96 |
| 4096, mismatch at 7 | 3.08 | 5.54 | 3.97 | 6.83 | 3.96 |
| 4096, mismatch at 127 | 3.56 | 79.13 | 4.42 | 92.37 | 4.39 |
| 4096, mismatch at 4095 | 38.69 | 2266.04 | 39.87 | 2709.05 | 39.24 |
| 4096 equal | 38.36 | 2266.18 | 39.21 | 2707.08 | 39.07 |
| 4096, right longer | 38.31 | 2269.77 | 39.19 | 2706.99 | 38.81 |

For 4096 equal bytes C4's interquartile intervals were 39.02–39.78 and 38.89–39.23 versus 38.10–38.60 native. Comparisons did not allocate under injected allocation failure. The [end-to-end consumer](../../../runtime_next/string/tests/consumer/use.phs) contains a four-byte equality and an immediate mismatch. It still allocates four times in both generations. Native took 15.24 ns with zero allocations. Separate allocation-count executables were used.

| Provider / client | C3 ns | C4 ns | C4 Q1–Q3 | Executable bytes C3 → C4 |
|---|---:|---:|---|---|
| C++ / C++ | 72.30 | 76.63 | 76.18–77.82 | 25600 → 25648 |
| C++ / LLVM | 77.61 | 83.14 | 82.70–83.21 | 26856 → 31000 |
| LLVM / C++ | 75.63 | 78.97 | 78.25–79.65 | 25520 → 25576 |
| LLVM / LLVM | 81.95 | 84.17 | 83.30–85.19 | 30872 → 30928 |

A disposable PHS variant first compared the leading bytes when count was positive, returning immediately for different values. In a separate paired run this reduced immediate mismatch from 3.95/3.96 to 2.21/2.19 ns and improved the mixed consumer by 2–4 ns. It increased four-byte equality from 3.73/3.95 to 4.20/4.18 and mismatch at seven from 3.96/3.95 to 4.40/4.62. Keep the simpler single range operation pending a broader workload decision.

## Generated code and compilation

Both optimized provider units contain direct memcmp calls (callq memcmp@PLT), no per-element loop in the comparator. The optimized C++ unit has three static sites and authored LLVM two across emitted functions and wrappers. Each nonempty comparison executes one. Empty intervals skip the call.

| Provider | Source bytes | Optimized IR bytes | Assembly text bytes | Archive bytes | SDK build ms |
|---|---|---|---|---|---|
| C++ | 31008 → 30211 | 95135 → 93915 | 80790 → 79887 | 33168 → 33176 | 1030 → 1016 |
| LLVM | 33405 → 34003 | 38961 → 37724 | 30360 → 28475 | 43620 → 43444 | 1131 → 1130 |

The compilation comparison alternated C3/C4 PHS sources with the C4 toolchain, four timed clean SDK builds after warmup. The isolated SDK build includes publication and native compilation. Treat small time differences as inconclusive. IR and assembly sizes describe provider.cpp or storage.ll alone. File sizes include alignment and metadata.

## Verification and reproduction

On dev002 use a scratch directory under the user's home, the default build and scpp_llvm_support. Keep C3 and C4 generations in distinct directories. Run from the repository root.

```bash
qa=compiler/tests/compiler_capabilities/unified_composition/runtime_composition
bash "$qa/range_check.sh" "$TMPDIR/ranges"
sdk=runtime_next/string/tests
bash "$sdk/boot.sh"
bash "$sdk/run.sh" "$TMPDIR/c4"
SANITIZE=1 bash "$sdk/run.sh" "$TMPDIR/san"
bash "$sdk/recovery.sh"
taskset -c 6 python3 "$sdk/prefix.py" "$TMPDIR/c3" "$TMPDIR/c4"
# After building both sets of loop binaries with the consumer section of bench.py
taskset -c 6 python3 "$sdk/stages.py" "$TMPDIR/c3" "$TMPDIR/c4"
```

All 16 range executions passed with ASan/UBSan across two layouts, two backends and O0/O2/O3/Os. The matrix checked 12 comparison rejection cases per layout/backend, emitted calls, four existing shared implementations and 36 incremental versus fresh edit steps including invalidation and recovery. Both bootstraps, all four SDK pairs in release and sanitizer builds, both allocation checks and both package recovery runs passed. Final release packages matched the timed generations. The full default suite passed 988/997 initially and three environmental failures passed in isolation. Same six outstanding as C3 (compiler_style, compiler_mysqli_native, compiler_json_native, generator_parity, runtime_family_contract, scalar_contract). No additional normalized local style findings.

Remaining decisions include early mismatch policy, literal comparisons without materialization and short-string storage. No general element comparator, case folding, runtime migration or new descriptor callback was introduced.
