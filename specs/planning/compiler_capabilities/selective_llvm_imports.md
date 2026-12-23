# Goal IV · Selective native implementation imports

Doc Status: planning

2026-12-17 · dev002 · baseline `080be12f8` · [B1.1 study](physical_descriptor_b11.md) · [Goal III](threaded_llvm_executor.md) · [Configuration](../../../compiler/docs/native_build.md#optional-native-helper-imports)

**Review recommendation.** Keep imports off by default. Prefer `owners4` for ownership-heavy applications using the threaded executor. Retain the eleven handwritten definitions while ordinary Clang and import-free builds depend on them. Review reducing the cost of checking an unchanged import configuration before expanding coverage.

## Eight implementation slices

1. **ABI audit.** [The source](../../../compiler/05_backend/emit_llvm/native/owners.cpp) checks allocation, counters, lifecycle and method layout against the C++ implementation. `scpp_owner_value(ptr, i64) -> ptr` may unwind. Identification takes three pointers, last-owner destruction takes a control pointer and unique destruction takes a slot pointer. The latter three are nonthrowing. Opaque pointers cannot encode the distinction between slot and control. Preserve the existing emitter contract, qualify archive and SDK together and test lifetime behavior.
2. **Publication contract.** [The inventory](../../../compiler/05_backend/emit_llvm/native/owners.imports.json) groups ordinary and replacement candidates. Selection lives outside the worker. A named profile selects groups from a single SDK bundle. The reserved replacement group may replace only available-external bodies or supply declarations. The worker has no hardcoded ownership names.
3. **SDK.** The optional `scpp_llvm_helpers` target compiles the same source with the support archive's Release configuration, PIC, function/data sections and libc++. [Publication](../../../compiler/06_native/llvm/publish.cmake) records hashes of the driver, support archive, layout facts and optimized bitcode. Publish the descriptor last. Mismatches fail closed. Keep SDK installations stable during a build. One published bitcode file was 16,480 bytes. A separate benchmark publication measured 752 ms for owner bitcode and 778 ms for the ordinary object. Applications do neither.
4. **Per-unit dependency.** [The planner](../../../compiler/host/llvm_imports.php) indexes direct calls and invokes in the emitter's text, follows reachable available-external bodies and stops at replacements. This is a bounded scanner for the current text emitter. It does not analyze general hand-authored LLVM or indirect targets. Profile selection is recomputed before reuse, including newly available candidates. A bundle revision invalidates all its consuming units together. Unrelated units keep their original keys.
5. **Threaded imports.** The v2 request attaches per-unit selections and one immutable byte identity. The executable validates and shares the bytes once. Each consuming context parses its own module. [The library](../../../compiler/06_native/llvm/batch.cpp) checks triple, layout, function type, calling convention, unwind and return assumptions and rejects unsupported ABI parameter attributes. It links only needed definitions before optimization and verifies again. Inferred facts such as readonly may differ. The ordinary archive supplies surviving calls. No helper definitions with external linkage were found in inspected application objects.
6. **Ownership coverage.** Three imports cover allocation from a value, identification and last destruction. The fourth adds unique destruction. Six grouped fixtures each ran with three helpers, four helpers and declarations-only native replacements, with C++ controls. All 18 passed, covering formation, capture, construction rollback, managed field writes, generalized results and record references. The dedicated lifecycle probe imported six operations, passed normal execution and returned the expected 86 for both overflow exits.
7. **Replacement.** The native profile additionally permits replacing eleven handwritten definitions. Only used bodies are imported. The declarations-only control removed the eleven bodies from scratch input, taking 47,077 bytes to 42,867. Both variants imported 11 bodies in the carrier unit, including ordinary helpers. Object disassembly and relocation text matched after removing the file header. Both stripped executables were 630,200 bytes but differed in binary contents. No production fast paths were removed.
8. **Equivalence and recovery.** All three profiles matched fresh IR, executable bytes and execution on initial build and after a caller edit. An unchanged build and identical-IR edit compiled nothing. In a separate 32-unit project with four consumers, enabling imports compiled four units. Switching between three and four with no unique operations compiled zero. A real bitcode revision rebuilt exactly those four units. Removing and restoring a candidate changed import counts from 12 to 8 and back. Damaged SDK, wrong target, digest mismatch, missing profile, wrong function type, calling convention, parameter ABI and replacement of a strong body were rejected. A valid retry preserved the runnable program.

The selection is scoped to one object.

```php
$selection = array_intersect_key($candidates, $seen);
if (!$selection) return $key;
$this->selected[$path] = $selection;
return llvm_toolchain::key([$key, $this->digest, $selection]);
```

The native definition remains available for calls that survive.

```cpp
body.setLinkage(GlobalValue::AvailableExternallyLinkage);
```

## Execution performance

Median ns per call, 20 samples per cell, 2,880 timings. Clang 18.1.3, O3, CPU 7, Ryzen 9 5950X, Linux x86-64, function/data sections, libc++, LLD section GC, prebuilt native runtime. The [carrier driver](../../../experiments/descriptor_carriers/driver.cpp) checks 1,024 inputs before timing 192 × 1,024 calls and verifies sums. Arm order is shuffled in reversed pairs. These controls use the real worker on the emitted kernel unit, with separate native driver and link. The integrated project builds below additionally exercise PHP planning.

| Workload | C++ | Clang IR | Plain | Three | Four | Replace | Decl only | ThinLTO | Full |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Shared copy | 21.47 | 27.11 | 27.27 | 21.40 | 21.47 | 21.60 | 21.42 | 22.36 | 21.57 |
| Implicit class | 21.68 | 26.98 | 27.18 | 21.47 | 21.62 | 21.43 | 21.39 | 22.46 | 21.65 |
| Weak lock | 21.70 | 27.76 | 27.80 | 21.49 | 21.69 | 21.72 | 21.63 | 22.55 | 21.60 |
| Expired lock | 22.21 | 27.79 | 27.74 | 21.79 | 22.06 | 21.81 | 21.62 | 22.80 | 21.84 |
| Unique move | 2.05 | 27.00 | 27.08 | 23.32 | 1.82 | 2.05 | 2.05 | 2.04 | 1.82 |
| Unique result | 24.79 | 34.19 | 34.30 | 29.51 | 27.54 | 26.84 | 26.87 | 23.52 | 24.47 |
| Shared result | 25.27 | 30.87 | 30.91 | 26.50 | 26.65 | 26.18 | 26.12 | 23.92 | 25.30 |
| Nullable integer | 1.37 | 1.36 | 1.36 | 1.13 | 1.13 | 1.36 | 1.36 | 1.36 | 1.13 |
| Result success | 21.10 | 36.57 | 36.61 | 36.88 | 37.12 | 36.96 | 36.96 | 34.33 | 32.60 |
| False sentinel | 2.02 | 1.80 | 1.80 | 2.02 | 2.02 | 2.03 | 2.02 | 2.02 | 1.81 |
| Bool sentinel | 2.02 | 2.02 | 2.02 | 1.80 | 1.80 | 2.02 | 2.02 | 2.02 | 1.79 |
| Nested result | 3.37 | 4.28 | 4.28 | 4.28 | 4.28 | 4.74 | 4.72 | 3.37 | 3.16 |
| Inline class | 2.02 | 1.80 | 1.81 | 1.80 | 1.80 | 2.02 | 2.02 | 2.02 | 1.79 |
| Nullable string | 111.83 | 145.49 | 145.88 | 147.25 | 148.17 | 145.25 | 145.03 | 139.70 | 140.09 |
| Failure mix | 32.80 | 50.26 | 50.28 | 51.28 | 51.00 | 50.54 | 49.98 | 45.13 | 45.52 |
| Nullable record | 2.03 | 2.74 | 2.74 | 2.90 | 2.94 | 2.99 | 2.98 | 2.04 | 1.82 |

The fourth helper changed `fn_exclusive` from allocation and destruction calls to `movq %rdi, %rax` and `retq`. This is a non-escaping kernel. The whole carrier object still has three unique-drop relocations with four imports, down from ten with three and thirteen with none. Allocation, identification and last-destroy relocations fell from 7, 7 and 12 to zero with three imports. Small changes in unrelated workloads and the remaining result costs warrant caution.

## Compilation and memory

Single carrier unit, six measured runs after warmup. Median ms, new worker per build, excludes source emission, SDK publication and execution. All builds linked and ran. Full visibility links the owner, error, cleanup and boxed bitcode controls. ThinLTO uses two backend jobs.

| Arm | Object | Link | Native wall | Stripped bytes |
|---|---:|---:|---:|---:|
| Clang IR | 55.23 | 35.41 | 90.70 | 630552 |
| Plain | 49.71 | 35.42 | 84.97 | 630552 |
| Three | 58.10 | 35.15 | 93.13 | 630520 |
| Four | 59.01 | 35.71 | 94.78 | 630344 |
| Replace | 56.89 | 35.46 | 92.54 | 630200 |
| Decl only | 57.34 | 35.85 | 93.06 | 630200 |
| ThinLTO | 31.98 | 107.11 | 139.17 | 626952 |
| Full | 208.88 | 35.97 | 244.93 | 628936 |

The four-helper import stage took 0.95 ms. Optimizer and code generation took 22.64 and 22.26 ms against plain 15.91 and 21.06 ms. The main cost was additional optimization.

Integrated 256-unit build, 32 ownership units including unique moves, eight lanes, CPUs 0–15, O2/g0, LLD section GC, warm qualification, no PCH, external cache or LTO. Prebuilt support and runtime archives. Four rotated builds per arm, medians in ms from retained compilation through publication excluding PHP startup and the subsequent execution check. Every primary function ran with its output checked. Independent median columns may not sum.

| Arm | Bodies | Overall | Native | Objects | Link and publish | No-op | Exe bytes |
|---|---:|---:|---:|---:|---:|---:|---:|
| Plain | 0 | 535.58 | 289.08 | 214.34 | 57.04 | 32.88 | 1126072 |
| Three | 96 | 538.32 | 298.56 | 220.84 | 61.18 | 36.83 | 1113128 |
| Four | 128 | 534.47 | 296.93 | 219.98 | 60.87 | 36.64 | 1104064 |
| Replace | 288 | 540.44 | 296.53 | 218.16 | 61.94 | 37.37 | 1104064 |

Four imports used 24.11 ms cumulative import, 34.17 ms parsing, 617.99 ms optimization and 423.64 ms code generation. Plain used 34.80, 461.95 and 595.01 ms respectively for the last three. Cumulative lane work differs from elapsed wall. Pure IR has no C++ frontend. The small total-time differences do not establish a build speedup. No-op verification now includes extra SDK hashing and a text demand scan.

Separate three-run medians of sampled worker RSS / PSS in MiB were 75.86 / 72.06 plain, 77.94 / 74.17 three, 77.87 / 74.05 four and 77.88 / 74.07 replacement. The 5 ms sampler can miss peaks. It excludes PHP and the linker.

## Reproduction

Build [the optional SDK](../../../compiler/docs/native_build.md#optional-native-helper-imports). Run [llvm_imports.py](../../../compiler/tests/retention/llvm_imports.py) with and without `--measure` under `CXX=clang++-18 taskset -c 0-15 python3 -Bu` on dev002. For the isolated controls run the following in a fresh scratch directory with `root` exported as the repository path.

```sh
python3 -Bu "$root/experiments/llvm_helper_imports/benchmark.py" emit
taskset -c 7 python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py"
python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py" fixtures
```

Compare object disassembly and relocations with `llvm-objdump-18 -dr --no-show-raw-insn` on `owners-native.o` and `decl.o` after dropping filename headers. The [control harness](../../../experiments/llvm_helper_imports/integrated.py) supplies published candidates to the same worker directly. The integrated host tests independently check the application-side selection and cache.

A separate Clang trace on the carrier IR after the suite measured no C++ frontend, 18.87 ms optimizer and 21.20 ms code generation passes. These nested timers cover part of compilation. The dev002 default preset at 24 jobs passed 954/979 in 92.29 seconds. The 25 failing names matched Goal III. LLVM emission took 2.33 seconds in isolation after exceeding three seconds under load. The import-free O0–O3, switching, cancellation and killed-worker tests also passed. Local syntax, configuration and whitespace checks passed with the same eleven pre-existing style findings in touched PHP files.
