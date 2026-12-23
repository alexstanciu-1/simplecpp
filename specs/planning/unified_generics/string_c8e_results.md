# C8E — Inline append and range transfer

Doc Status: planning

[Audit](string_c8_append_range_audit.md) · [Measured medians](string_c8e_measurements.csv) · [Driver](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/append_bench.py)

## Scope and reproduction

Compared b17c0cd1e with C8E on dev002, Ubuntu Clang 18.1.3, libc++, O2, PHP 8.5, compact profile and unified generics. From a built checkout, run `python3 compiler/tests/compiler_capabilities/unified_composition/runtime_composition/append_bench.py OUT --thin --reference ROOT` with SCPP_COMPACT_BUFFER=1 and SCPP_SHARED_GENERICS=unified. ROOT contains the reference compiler and its three matching static archives in libs/. Use the same runtime headers. Three shuffled builds and 15 shuffled executions pinned to CPU 6 per arm. The timed native build includes the emitted unit, auxiliary sources and link. The separately compiled observation driver and reusable helper bitcode are outside it. PHP wall includes process startup. Backend time is the compiler's lower and emit timer.

The driver checks all bytes outside the timed interval, checks sums and wraps operator new. Fill includes fresh construction, reserve, append and delivery to an existing owner. The emitted move assignment currently makes a snapshot. Above 23 bytes that costs two allocations per call including the original allocation. A separate scan takes a prepared owner. Terminated includes reserve, append, a live zero, scan and release with zero allocations through 22 payload bytes and one above. Fit uses preallocated distinct owners, with the first write extending live count and subsequent writes replacing. Fresh uses grow_and_copy_from on a fresh owner including destruction. Shift overlaps by one byte and does not allocate. The CSV includes 0, 1, 21, 22, 23, 24, 256 and 4096 plus a constant-size local. Times are ns per invocation. Separate workload times do not add up to the combined workload.

## E2 checkpoint

A fitting C++ transfer called inline_access::transfer and then buffer_range. Exposing these two short boundaries lets Clang fold layout and managed branches. Reserve reuses ordinary growth with embedded storage exempt from freeing. The initial isolated 22-byte C++ fit went from 10.55 to 4.71 ns, overlapping shift from 10.02 to 6.11. Reserve-only static frame went from 72 to 56 bytes. LLVM already had checked memmove and the disjoint helper above 2048 bytes. Retained native revalidation on the growing edge to preserve atomic acquisition, overlap and rollback. Replayed 1600 transfer distance controls. No change to the threshold.

## E3 and E4

[Shared lowering](../../../compiler/05_backend/lowering/structured.php) establishes a fresh, empty local and a successful reservation covering the bound, or a constant trip count within inline capacity. A zero-based strict counted loop with one independent trivial append can use the induction index as the slot and the final index as the published count. This also handles zero trips. A masked narrowing needs a proven range. No duplicated loop, speculative growth or runtime fallback branch. Unproven cases keep checked append. Both emitters select storage before the loop. Optimized IR has packed byte stores and both executables have paddb and movdqu in the terminated function.

| Workload | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Fit 22 | 9.32 | 5.07 | 4.88 | 5.10 |
| Shift 22 | 9.15 | 6.14 | 6.10 | 6.06 |
| Terminated 22 | 29.60 | 15.54 | 41.70 | 8.41 |
| Terminated 23 | 53.34 | 30.94 | 51.77 | 27.48 |
| Terminated 256 | 481.30 | 189.93 | 308.67 | 54.43 |
| Terminated 4096 | 7451.15 | 2822.24 | 4537.09 | 545.81 |
| Fill and deliver 4096 | 4840.50 | 175.92 | 4170.13 | 194.36 |
| Fit 4096 | 54.70 | 47.42 | 48.91 | 49.22 |
| Fresh 4096 | 82.31 | 79.07 | 83.45 | 81.64 |

| Build | Lower/emit ms | Native ms | Emitted bytes | Prelink optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|
| C++ before | 2.44 | 326.5 | 32398 | 93705 | 648888 |
| C++ after | 2.42 | 337.0 | 32564 | 103286 | 649608 |
| LLVM before | 2.13 | 95.2 | 54638 | 39993 | 676896 |
| LLVM after | 2.12 | 94.7 | 54203 | 45311 | 680464 |
| C++ after ThinLTO | 2.42 | 361.3 | 32564 | 103296 | 646752 |
| LLVM after ThinLTO | 2.08 | 187.2 | 54203 | 45321 | 670192 |

C++ static frames for terminated, fill, scan and reserve went from 104/136/8/72 to 40/104/8/56 bytes. LLVM went from 40/72/8/8 to 56/72/8/8. These exclude called frames. Static frame growth and additional optimized IR are real costs.

ThinLTO covered application code and, for LLVM, the prebuilt inline support module. The rest of the runtime remained ordinary archives. C++ terminated at 4096 reached 989 ns, LLVM 545 ns. LLVM still calls grow and drop. The isolated 4096-byte scan varied considerably with build layout, including 1845 ns for C++ and 1817 ns for LLVM without LTO versus 913 and 2732 ns with it. An earlier C++ scan slowdown at E2 did not persist in the matched comparison. Do not attribute scan changes to the append proof. Keep production defaults.

## Qualification and remaining work

- All 448 matrix executions passed across 28 families, four policies, two backends and unified/forced modes. Each unified policy per backend retains 218 shared and six concrete implementations across independent programs. The large record and nullable text retain put, change and get. Forced runs have 224 concrete definitions. No matrix body used the new window.
- 40 focused inline executions passed across O0/O2/O3/Os on both backends. Checked the two eligible loops, 127/128 count transition, promotion, embedded zero, high bytes, catch-visible partial capacity failure, throwing input, out-of-range narrowing, self-feeding aliases, changing limit and break. Narrowing terminates with the checked diagnostic. An authored exception exercises catch. Existing controls cover managed rollback and permutations. The shared definition counts remain 6/11/11 for inline and the two permutations with zero concrete fallback.
- ASan and UBSan on C++ and ASan on direct IR with the existing allocator mismatch suppression. Preset archives were built normally. Compact incremental equivalence passed 64 edits per backend across four flavors. Replayed width, compact, retained, range, permutation, private-header, standalone bootstrap and sanitized SDK cross-backend combinations. Heap-only control LLVM emitted identical ops. C++ heap-only byte throughput was 1.183 to 1.186 ns per element.
- Follow up separately on snapshot delivery, scan sensitivity, LLVM frame growth and generic transports. C8D still needs the SDK representation switch, bridge, capacity arithmetic and bootstrap validation. This probe measures buffer code and cannot establish production string performance against std::string.
