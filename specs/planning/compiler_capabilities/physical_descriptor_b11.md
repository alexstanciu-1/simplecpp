# B1.1 · Importing native owner operations and reusing compiler processes

Doc Status: planning

2026-12-17 · [B1 baseline](physical_descriptor_b1.md) at `b9e435ea3` · [Reproduction](../../../experiments/llvm_helper_imports/README.md) · [Queue](physical_type_descriptors.md#goal-queue)

**Decision for review.** Pilot a small pool of independent LLVM workers per build, with a prepublished owner bitcode bundle and ordinary native fallback. Treat worker reuse and helper imports as independent switches. Measure a production-shaped pilot before enabling either by default. No compiler, runtime, metadata, source contract or ABI changes in this experiment.

## 1. Build audit

[Native build](../../../compiler/host/native_build.php) uses Ninja, per-input Clang compilation, dependency files, optional partition PCH and a separate link. The existing PHP frontend service, qualification and build records reduce repeated work but do not retain Clang instances. [LLVM tooling](../../../compiler/tools/lowered_ir.php) writes independent modules. This experiment drives those files outside the production build. Object cache hits remain cheaper than a worker request.

## 2. Native publication

Clang 18.1.3 on dev002, Ryzen 9 5950X, Linux x86-64, O3, libc++, PIC worker, function/data sections, LLD section GC. The ordinary [owners.cpp](../../../compiler/05_backend/emit_llvm/native/owners.cpp) includes the existing ownership implementation. One measured publication cost 755 ms for owners.o and another 748 ms for 16,500 bytes of optimized owners.bc. Publish once per compatible SDK build. Repeating this cost on application builds would overwhelm the savings. Keep the ordinary native definitions for calls that survive optimization.

## 3. Selected imports

[Worker](../../../experiments/llvm_helper_imports/worker.cpp) keeps the target machine and bitcode bytes, creates a fresh LLVM context per object, verifies before and after O3, and uses LinkOnlyNeeded with available_externally bodies. Selection covers scpp_owner_value, scpp_owner_identify and scpp_owner_destroy_last. The experiment parses the bundle for each selected request, including requests that import nothing. Skip irrelevant modules using actual declaration demand in a production pilot. Check the target, layout, function type and calling convention. A production gate also needs ABI attributes, toolchain identity, debug/instrumentation options and dependency qualification.

## 4. Performance comparison

The same [16 kernels](../../../experiments/descriptor_carriers/current.phs) and separately compiled [driver](../../../experiments/descriptor_carriers/driver.cpp) ran pinned to CPU 7. Seven builds × 20 samples × 16 workloads = 2,240 timings. Each sample checks 1,024 inputs before timing 192 × 1,024 calls and verifies the sum. Shuffled pairs run in reverse order. Medians in ns per call. Plain uses the worker with B1 unchanged. Native replaces used B1 bodies and imports the three selected helpers. Full links owners, errors, cleanup and boxed bitcode before worker optimization. The driver and runtime archive stay native in every arm.

| Workload | C++ | B1 Clang | Plain | Selected | Native | ThinLTO | Full |
|---|---:|---:|---:|---:|---:|---:|---:|
| Shared copy | 21.55 | 27.14 | 27.12 | 21.37 | 21.40 | 22.24 | 21.38 |
| Implicit class | 21.44 | 26.95 | 26.93 | 21.38 | 21.42 | 22.17 | 21.31 |
| Live lock | 21.56 | 27.59 | 27.56 | 21.40 | 21.38 | 22.12 | 21.31 |
| Expired lock | 22.00 | 27.57 | 27.58 | 21.60 | 21.60 | 22.39 | 21.59 |
| Unique move | 2.01 | 26.90 | 26.89 | 23.13 | 22.96 | 2.01 | 1.79 |
| Unique result | 24.54 | 34.04 | 34.11 | 29.35 | 29.36 | 23.10 | 24.21 |
| Shared result | 25.26 | 30.87 | 30.71 | 26.26 | 26.12 | 23.45 | 24.91 |
| Nullable integer | 1.33 | 1.34 | 1.33 | 1.11 | 1.12 | 1.33 | 1.11 |
| Result success | 20.87 | 36.35 | 36.36 | 36.68 | 36.65 | 33.96 | 32.15 |
| False sentinel | 2.02 | 1.79 | 1.78 | 2.00 | 1.78 | 2.01 | 1.79 |
| Bool sentinel | 2.01 | 2.01 | 2.01 | 1.78 | 2.01 | 2.01 | 1.79 |
| Nested result | 3.34 | 4.23 | 4.23 | 4.23 | 4.24 | 3.35 | 3.12 |
| Inline class | 2.00 | 1.79 | 1.79 | 1.79 | 1.79 | 2.01 | 1.79 |
| Nullable string | 110.18 | 143.86 | 143.82 | 145.83 | 145.23 | 136.98 | 136.92 |
| Result with failures | 32.52 | 49.85 | 49.69 | 50.11 | 50.05 | 44.21 | 45.01 |
| Nullable record | 2.01 | 2.71 | 2.71 | 2.85 | 2.75 | 2.01 | 1.79 |

Live lock interquartile ranges were 27.36–27.67 ns for B1, 21.12–21.43 selected and 21.14–21.52 full. The last two overlap. Disassembly of fn_observe shows all three named calls gone with selected imports. Allocation, deallocation, indirect cleanup and unwinding remain. ThinLTO needs -flto=thin on the final Clang link as well as both sets of objects. A control without the final flag retained all three calls and measured 27.41 ns. Only the corrected run appears above.

Build times in ms. Ten forced native builds after warmup, independently computed medians. Pipeline uses six additional forced builds from a new PHP process through link, with the benchmark driver, support artifacts and runtime already published. It excludes execution. Worker arms reuse the process unless marked fresh. Full includes llvm-link. ThinLTO uses two configured linker jobs under the same CPU affinity. This is a carrier benchmark build, not a clean SDK or whole-project build.

| Arm | Object | Link | Object + link (IQR) | Pipeline | Stripped bytes |
|---|---:|---:|---:|---:|---:|
| C++ | — | — | — | 523.73 | 627024 |
| B1 Clang | 54.51 | 34.85 | 89.41 (88.82–89.82) | 204.54 | 630552 |
| Plain | 36.05 | 35.92 | 72.11 (70.79–72.95) | 187.17 | 630552 |
| Selected | 43.34 | 36.02 | 79.07 (78.80–79.83) | 193.93 | 630520 |
| Fresh selected | 54.33 | — | — | 206.55 | — |
| Native | 41.86 | 36.14 | 77.87 (77.41–78.53) | 191.66 | 630360 |
| ThinLTO | 30.99 | 105.52 | 136.78 (135.93–138.18) | 254.70 | 626952 |
| Full | 190.86 | 37.33 | 228.26 (227.59–229.15) | 345.04 | 628936 |

Selected adds 7.29 ms of object work against the same warm worker. Parse, import plus verification, optimization and code generation measured 1.08, 0.86, 19.81 and 21.48 ms versus plain 1.06, 0.17, 14.41 and 20.28. Most extra time is optimization. Eight separate PHP runs measured 113.40 ms LLVM wall, 0.42 publication, 2.61 body, 3.03 lowering and 1.46 emission. C++ wall was 113.71 ms. These internal timers can overlap. The new-process PHP cost bounds the single-unit win.

## 5. Retiring handwritten bodies

The native arm used ten native bodies on the carrier unit. A separate declarations-only input removed the eleven handwritten definitions before parsing, reducing 47,077 bytes to 42,867. It still imported ten bodies and produced the same stripped size as native. Live lock measured 21.47 ns. This supports eventual single sourcing from C++, subject to toolchain coverage. Keep the [handwritten IR](../../../compiler/05_backend/emit_llvm/owner_fast_paths.ll) until the fallback and portability review.

The unique kernel retained scpp_owner_drop_unique. An additional 12-sample paired diagnostic added only that fourth import to selected. Unique move fell from 23.28 to 1.79 ns and unique result from 29.54 to 27.33 ns. Live lock went from 21.48 to 21.40 ns. The simple move can optimize away allocation in this kernel. Escaping addresses and result transport remain separate problems. The fourth import has no repeated compile-time comparison yet.

## 6. Multiple units, caching and process count

Nine independent emitted units, four with owners, four scalar and one entry. Six measured forced object builds after warmup. Every batch linked and returned the expected sum outside the timer. Cold means a new process per lane with warm filesystem caches. A homogeneous C++ command template came from one driver qualification outside the timing. Four lanes used CPUs 4–7 and static round-robin scheduling.

| Object time in ms | Clang per unit | Fresh batch | Warm pool |
|---|---:|---:|---:|
| LLVM selected, one lane | 167.11 | 49.64 | 38.65 |
| C++, one lane | 258.70 | 122.11 | 105.41 |
| LLVM selected, four lanes | 59.82 | 28.49 | 15.64 |
| C++, four lanes | 84.27 | 61.23 | 41.84 |

Clang uses ordinary B1 for LLVM. One new selected worker per unit took 129.66 ms. Reusing the worker cuts nine backend launches to one or four per fresh build and zero new launches on warm batches. Warm LLVM plain took 26.81 ms and native 36.26 ms serially. Separate cc1 invocations still took 256.14 ms. Reusing the frontend process matters more here than bypassing driver argument handling. These tiny files emphasize fixed costs. PCH-heavy builds need their own test.

The [cache simulation](../../../experiments/llvm_helper_imports/pieces.py) rebuilt 9 → 0 → 1 → 4 units on first use, unchanged input, one source edit and a helper bitcode revision respectively. The revision changed source provenance, preserving behavior. The test hashes worker and IR, records bundle dependency for consuming units and renames complete temporary objects. It always relinks for verification. A real cache must also track dependencies discovered by the frontend, flags, ABI, SDK and target, import policy and missing candidate definitions. Publish immutable generations, use one writer per key and retire old workers on qualification changes.

## 7. Correctness and limits

Six grouped fixtures passed in each of selected, declaration-only native and fourth-import modes, 18 runs with C++ controls and optimized LLVM. These cover owner formation, capture and lifetime, construction rollback, managed field writes, generalized results and record references. The dedicated declarations-only probe imported six operations, passed lifecycle checks and both overflow exits (86). Incompatible target and function type were rejected before object output. No externally defined scpp_owner_* symbols appeared in the inspected application objects. Resident LLVM RSS stayed at 62,976 KiB at samples 0, 10 and 100 after warmup. This short run cannot establish a long-running daemon memory bound. No full CTest rerun or cross-target qualification.

## 8. Proposed sequence

1. Try per-build LLVM workers first, bounded by dirty units, available jobs and memory. Preserve individual object files, diagnostics and cache keys. Keep the driver fallback. Measure a real incremental project with the same PCH and native dependencies before deciding on residency across builds.
2. Independently pilot a published four-operation import set. Compare against plain workers. Check the small control regressions, especially false sentinel and nullable record, with isolated kernels and different link layouts. Retain ThinLTO as a reference for managed results.
3. Evaluate replacing handwritten bodies only after testing toolchain mismatch, fallback performance, failed jobs, debug builds and unwinding. A pool needs crash isolation, cancellation, bounded memory and deterministic dependency publication. A separate Clang frontend integration adds version-specific cc1 maintenance. Qualify it independently. Keep the existing host unchanged pending review.
