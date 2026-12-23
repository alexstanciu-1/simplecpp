# B1 · Optimizer visibility for application owners

Doc Status: planning

2026-12-17 · Baseline `c81209b9a` · [Goal queue](physical_type_descriptors.md#goal-queue) · [Earlier study](../benchmarks/descriptor_carriers/README.md)

**Decision for review.** Keep all six visible operations. Ordinary LLVM improved live and expired observation by 10.0% and 9.2% including construction. The target of closing the gap to within 5% of C++ remains unmet for these workloads. Allocation visibility warrants a separate decision. No change to source semantics, control or handle layout, exported ABI, runtime metadata, preparation or C++ code generation.

## Implementation and safety

1. Rebuilt the [production carrier fixture](../../../experiments/descriptor_carriers/current.phs) on dev002 with the B0.1 compiler and preserved its emitted files and objects.
2. [Native assertions](../../../compiler/05_backend/emit_llvm/native/owners.cpp) check the weak count at offset 4 and the second callback slot in the lifecycle table, alongside the existing strong count and table checks. The native owner object has the same 43 externally defined symbol names and kinds.
3. LLVM bodies (then `owner_fast_paths.ll`, now [indexed](selective_ownership_visibility.md)) make weak retain and lock available to the optimizer. Lock returns empty for null and zero strong count, including an unpublished constructor. A live lock calls the existing checked retain. Overflow traps on both paths. These non-atomic operations apply only to thread-confined application controls.
4. Weak release decrements the weak count. The last weak release calls the native allocation's disposal callback. Last strong destruction stays native and holds the implicit weak reference until payload destruction finishes. The existing external helper definitions still support unoptimized callers.
5. The conditional experiments below supported retaining both replacement operations and take. Replacement publishes the acquired hold before releasing the old one. A temporary slot reuses the drop body. Take clears the source. No payload-specific versions were introduced.
6. [Permanent probe](../../../compiler/tests/compiler_capabilities/owner_fast_paths.cpp) uses a separate lifecycle table, observes the destination during destruction, checks empty and expired locks, self-replacement, take, distinct destruction and disposal, and checks both overflow traps on Linux x86-64. The [grouped runner](../../../compiler/tests/compiler_capabilities/run.py) optimizes the IR bridge at O2 and checks the six helper references disappear. Ordinary O0 tests exercise the native fallback.
7. Compared normal, ThinLTO and directly linked support bitcode. Native allocation, identification and destruction experiments below were isolated from production.

The live lock path reuses the checked strong retain. The final weak release uses the actual allocation's lifecycle table.

```llvm
%held = call ptr @scpp_owner_retain_shared(ptr %owner)
ret ptr %held
```

```llvm
%callback = load ptr, ptr %field
call void %callback(ptr %owner) nounwind
```

## Execution

Median ns per call, lower is better. The [driver](../../../experiments/descriptor_carriers/driver.cpp) checks every input and the accumulated result. Each build ran 16 samples of 128 × 1,024 calls per workload after 1,024 checks, shuffled in pairs with reversed order. All 16 workloads ran on each of ten builds. The caller stayed separately compiled. Each row includes the construction and cleanup performed by the source function.

| Kernel | C++ before → B1 | LLVM before → B1 | LLVM ThinLTO before → B1 | LLVM visible before → B1 |
|---|---:|---:|---:|---:|
| Shared copy | 20.82 → 20.94 | 26.69 → 26.28 | 21.87 → 21.89 | 20.98 → 21.01 |
| Implicit class | 20.82 → 20.88 | 26.21 → 26.69 | 21.87 → 21.98 | 21.04 → 21.03 |
| Live lock | 20.84 → 21.03 | 29.75 → 26.76 | 21.94 → 21.96 | 21.12 → 21.09 |
| Expired lock | 21.24 → 21.37 | 30.17 → 27.39 | 22.14 → 22.20 | 21.36 → 21.28 |
| Shared result | 24.44 → 24.53 | 31.45 → 29.74 | 23.25 → 23.35 | 24.72 → 24.63 |
| Unique move | 1.76 → 1.76 | 27.74 → 26.75 | 1.98 → 1.98 | 1.76 → 1.76 |
| Unique result | 23.80 → 23.85 | 35.68 → 33.93 | 22.82 → 22.95 | 23.82 → 23.77 |

C++ ThinLTO live and expired medians were 21.02 → 21.11 and 21.69 → 21.75. The ordinary C++ carrier translation unit compared byte-identically. Small timing shifts on unchanged code illustrate run variation.

### Existing handle, allocation outside the timer

A separate native driver passes a retained observer by reference across the translation unit boundary. It checks the sum and both counters after each run, drops the sole strong hold between states and releases the observer after both. Each median covers 24 samples of 1,048,576 calls after 4,096 warmups. The function includes copying the observer, locking, reading or selecting the fallback, and cleanup.

```php
struct Held { public int $n = 9; }
function probe_weak(const weak<Held> &$watch): int {
    $copy = $watch;
    $b = lock($copy);
    if ($b === null) { return 7; }
    return $b->n;
}
```

| State | C++ before → B1 | LLVM before → B1 |
|---|---:|---:|
| Live | 1.316 → 1.315 | 4.421 → 1.536 |
| Expired | 1.534 → 1.554 | 4.384 → 1.335 |

### B1.5 decision

The screening module adds two kernels with two allocations each. One replaces a weak handle with the other observer, self-assigns, clears the previous strong owner and locks the new observer. The other performs the analogous shared assignment, self-copy and clear. The same driver checked returned integers. Each comparison adds only the named body to the indicated control. Two alternating-order runs used 20 and 24 samples per build, 256 × 1,024 calls per kernel.

| Change and workload | First run | Repeat |
|---|---:|---:|
| Weak-only → add shared replacement, shared assignment | 54.69 → 51.75 | 54.13 → 51.37 |
| Above → add weak replacement, weak assignment | 54.98 → 53.43 | 54.40 → 52.66 |
| Weak-only → add take, unique result | 35.51 → 33.97 | 35.25 → 33.64 |

With all six operations the repeat yielded 51.43, 52.52 and 33.54 ns respectively. The screening variants changed helper visibility in temporary emitted IR. The production compiler was measured separately in the main table.

### Remaining gap

The optimized live kernel loses both weak drop calls, weak retain and lock. The ordinary path still calls `scpp_owner_value`, `scpp_owner_identify` and `scpp_owner_destroy_last`. A separate 16-sample diagnostic exposed selected Clang-generated definitions from the native owner object as available externally, retaining its compiled fallback. The full visibility reference links owners, cleanup, errors and boxed support bitcode before optimization.

| LLVM visibility | Shared copy | Live | Expired |
|---|---:|---:|---:|
| B1 ordinary | 26.33 | 27.03 | 27.71 |
| Identify only | 26.42 | 27.11 | 27.22 |
| Destroy-last only | 26.31 | 26.90 | 27.14 |
| Value allocation only | 23.35 | 24.13 | 24.25 |
| Value allocation and identify | 22.20 | 22.45 | 23.45 |
| All three | 21.73 | 22.07 | 22.54 |
| Full visibility | 21.06 | 21.43 | 21.62 |

Allocation visibility produced the largest isolated improvement. The optimized assembly still contained allocation calls. Review importing selected native definitions before considering further handwritten LLVM or layout changes.

## Compilation and size

dev002, CPU 7, Clang/LLVM 18, libc++, C++23, O3, no debug information, function/data sections and LLD section GC. One job, no PCH or compiler cache, prebuilt runtime archive reused. Six alternating forced builds per backend and revision, rebuilding the application kernel, driver and LLVM support objects. Medians in ms. Frontend and backend are cumulative Clang time-trace totals. Native wall includes link and driver overhead. Total includes PHP and native wall. Verification and executable checks were timed separately from the build. ThinLTO used two linker jobs and the same ordinary runtime archive. The following build times are for normal builds only.

| Stage | C++ before → B1 | LLVM before → B1 |
|---|---:|---:|
| PHP process | 112.72 → 114.33 | 113.98 → 114.38 |
| Clang frontend | 1,204.88 → 1,201.14 | 2,146.23 → 2,135.65 |
| LLVM optimization and code generation | 78.18 → 78.66 | 244.71 → 244.89 |
| LLD | 36.15 → 35.82 | 35.90 → 36.64 |
| Native wall | 1,372.75 → 1,369.32 | 2,569.33 → 2,556.70 |
| Total wall | 1,485.47 → 1,484.26 | 2,683.32 → 2,671.51 |

Build medians differ by less than 0.5%. The LLVM interquartile intervals overlap (2,679–2,686 and 2,659–2,681 ms). A separate 25-process probe gave LLVM preparation including module read 6.605 → 6.620 ms, lowering 2.958 → 2.944 ms and emission 1.378 → 1.367 ms. PHP peak increased 7,552 bytes. C++ peak was unchanged.

Six measured incremental C++ cycles after startup used the A4–A6 record edit fixture. Local and layout edits rebuilt one object each and the no-change case rebuilt none. Total wall was 97.25 → 96.50 ms, 96.63 → 96.41 ms and 0.762 → 0.768 ms respectively.

LLVM kernel source grew 44,452 → 47,077 bytes. Every LLVM unit that requests owner support receives the additional definitions. Optimized textual IR shrank 58,658 → 56,720 bytes. The live lock function alone grew 3,321 → 4,670 bytes. Stripped executable size was 630,824 → 630,552 bytes for LLVM and 627,032 both times for C++. LLVM text was 621,995 → 621,735 bytes. The linked ThinLTO executable stayed at 626,952 stripped bytes.

An isolated instrumented run counted 93 statement visits, 164 expression visits, 34 carrier descriptor requests and 9 builds on each backend before and after B1. PHP memory at reporting was unchanged for C++ and rose 7,552 bytes for LLVM. Linker wrappers around C++ allocation and deletion operators counted two allocations and two frees per invocation for shared copy, live lock, expired lock and shared result on both backends in both revisions.

## Verification and change size

- All 154,872 write decisions, 72 formation checks, 1,150 restrictions and 714 runtime-state expectations matched the saved stage observations. Re-emission of 146 batches per backend matched all 79,606 C++ files. Of 79,751 LLVM-side files, 26,477 changed solely by substituting the exact B1 owner helper block for the baseline block. All remaining files matched byte for byte. This matrix comparison covers stages and emission. Matrix executables were not rebuilt or rerun.

- `ctest --preset default -j24` passed 952/977 in 89.61 seconds on dev002. All 26 grouped capability tests passed. The same 25 failing test IDs and names remain as B0.1. The updated owner capture test passed in isolation in 2.76 seconds.
- Additional O2 builds of owner capture, construction, formation, managed field writes and generalized results passed on C++ and LLVM, including exception unwinding. The optimized probe checked that all six direct helper references disappeared. Local LLVM verification, PHP lint and the edited emitter's style check passed.
- Handwritten compiler including native assertions and IR added 96 lines, changed 3 and removed 2. Tests added 99 lines and changed 1. Documentation added 123 lines and changed 5. Generator, generated PHP and runtime sources were unchanged. Counts pair replacements per zero-context diff hunk.
- No observed API retry or unexplained interval over four minutes.
