# Goal 12 — Reference storage, physical delivery and suspended operations

Doc Status: planning

This run compares the worktree at the end of [Goal 11](goal11.md) with the next two hours of consolidation. Goal 11 was still uncommitted at the start. The benchmark reference was an independent copy of those files, including its generated modules. Git HEAD alone points to Goal 10 and cannot reproduce that baseline.

The new reference and generator groups improved from 44 to 264 passes out of 264 at `-O2`. The [generic matrix](#generic-applications) has 24 remaining specializations, all for vector mutations involving unlike enum representations. The [width conflict](#the-width-conflict) is separate. A guard prevents incompatible references from reaching native code and blocks 21 previously passing LLVM probes. Decide how to convey the actual slot width before attempting to recover those calls.

## What changed

### Field delivery

The same generic field expression can denote a storage location, a value that permits absence or a value that requires presence. For example, after substituting a required class handle for A, a struct field of A can still be empty. Passing that field as an exact reference to required A is invalid even if the current handle is live. Reading the field into a required A checks presence. Copying it to a second field or comparing the stored handles preserves the empty state.

[Preparation](../../../compiler/04_analyze/prepare/record_projection.php) records the exact-reference requirement separately from the copy provider, including through sibling methods. Substitutions that cannot honor the reference are checked by ordinary preparation. A read that needs presence selects the checked delivery provider. The provider handles the check and delegates to the existing owner copy. Both backends keep ordinary identity comparison and whole-field copying independent of this provider. A resize fill expression is evaluated even when the vector shrinks.

The projection collector distinguishes the two uses directly.

```php
if ($value->call_borrow) $this->exact[$slot] = true;
elseif (!$value->type_def()->promises(Generic_Capabilities::INTEGER)) $this->providers["read$slot"] = [$slot, generic_projection::delivery];
```

[Call lowering](../../../compiler/05_backend/lowering/calls.php) selects a borrowed field and retains its shared receiver before dispatching to an ordinary or shared generic target. A later argument can rebind the original variable. The callee still sees the selected owner. If that argument updates the same object, a view observes the change and a value input retains its snapshot.

### Physical values and closures

* Ordinary scalar parameters, callback signatures, returned aliases, iteration copies and generator frame slots use the prepared scalar storage facts. A stored byte takes a byte in class and struct fields. A by-value traversal can use an independent addressable local. A writable traversal keeps the original slot.
* A lexical closure has a fixed capture location. The closure entry can use the physical type of the selected slot even when several representations of the source type exist elsewhere. A vector flag is a native bool reference. In the first trial C++ could not bind a uint8 reference to this slot. Nested capture and callback-view invocation now use its native type.
* Enum Element admission uses the validated physical tag. The source backing still determines the value returned by `enum_value`. A fixed integer enum and its vector can share the same transfer descriptor when both use the same physical type. The [eligibility check](../../../compiler/types/definition.php) leaves the wider-slot path on ordinary specialization.

The [closure lowering](../../../compiler/05_backend/lowering/callables.php) uses the selected place.

```php
$place = $this->reference($capture->initializer);
if ($place->type !== 'i64') $types[count($inputs)] = $place->type;
$inputs[] = 'place';
$captures[] = $place;
```

### Suspended operations

A suspended computation with addressable inputs can call ordinary lowering, including prepared conversions, checked arithmetic and generic calls. Binary64 and subword captures retain their addressable storage. The cursor path for a captured vector uses checked reads in source order. The [LLVM emitter](../../../compiler/05_backend/emit_llvm/function.php) shares its signed division and remainder sequence with generic integer calculations and connects the zero-divisor case to the cursor unwind edge. The separately tested failures observe the first yield, one finalizer and the precise runtime error. A local default-initialized inline record used across yield still fails lowering in an exploratory probe. An unpublished vector of mixed values is a separate formation limit.

## The width conflict

A single source-level reference type can refer to multiple physical slots. For example, a small enum field may occupy one byte while the same value inside a retained hash occupies eight. A normal reference parameter today has one fixed load and store width. Using a copy with late write-back would lose immediate alias visibility and can change what a second argument or a throwing callee observes.

The compact experiment passed all 288 individual field, local and reference-return runs, compared with 230 on the Goal 11 snapshot. It also broke previously working writable enum collection calls. That experiment was withdrawn. The retained implementation keeps normalized enum references. It checks the incompatible concrete binding at lowering, before an eight-byte access can touch adjacent fields. This is a backend limitation. Source admission and the public runtime ABI are unchanged. Some programs which previously emitted code now stop at this check, including cases where one platform happened to print the expected value.

The [separate probe](../../../compiler/tests/compiler_capabilities/unified_composition/diagnose_slots.sh) runs 79 independent applications on each backend. It reports runtime passes and unavailable layouts separately. The incompatible layouts remain open. The probe requires every currently working shared read to keep passing.

On the same 79 default-route probes the Goal 11 C++ backend had 24 passes, 39 native build failures and 16 emission failures. LLVM had 45 passes, 18 execution failures and 16 emission failures. The 21 previous LLVM passes that now stop at lowering all made a width-incompatible call. Treat this loss of availability as an open regression even though the guard prevents invalid access.

| Application | Cases | Default, each backend | Forced specialization, each backend |
|---|---:|---|---|
| Generic view, forwarded view and equality on compact fields | 24 | 24 executed | 24 blocked |
| Exact ordinary field reads and writes through struct or class receivers | 24 | 24 blocked | 24 blocked |
| Callback views, paired callback and writable generic reference | 24 | 24 blocked | 24 blocked |
| Narrow or boolean vector slot passed directly to a helper | 7 | 7 blocked | 7 blocked |

A follow-up should decide whether to pass the actual width with private scalar borrows. Any implementation must preserve live aliases, forwarding, reference returns, nested captures, exceptions and separate compilation. It should compare code size and performance against the fixed-width route. This run adds no width argument and no per-width variants of ordinary functions.

Two wider exploratory sweeps independently exercised this boundary. In 288 ordinary field and local runs, 192 passed and the guard stopped 96. In 72 live hash and vector alias runs, 46 passed, 14 stopped at the guard and 12 used unpublished runtime specializations. Neither sweep produced a native build or execution failure on the final compiler. These probes overlap the permanent tests and are excluded from the totals below.

## Verification on dev002

### Generic applications

[Per-suite outcomes](goal12_matrix.csv) cover 33 suites. The three visibility policies agreed on the outcome of every application and the provider lists were identical. The default shared 98.81% of executable applications. An application is a test of a particular substitution. Several applications can share a single body.

| Outcome | Unified, each visibility policy | Forced specialization |
|---|---:|---:|
| Shared | 1,994 | 0 |
| Specialized | 24 | 2,015 |
| Lowering gap | 0 | 3 |
| Expected semantic diagnostic | 23 | 23 |
| Missing runtime publication | 4 | 4 |
| Outside the current declaration arity | 132 | 132 |
| Total | 2,177 | 2,177 |

All 24 default specializations are mutations where the enum tag and vector storage differ. The six operations are replace, append, fill, writable traversal, swap and forwarding. The 42 equal-width applications share implementations. The three forced lowering gaps are compact Shade borrows in two compareForward applications and one compareMixed application. Their shared implementations pass. Three required class borrows previously accepted by shared preparation now receive the same diagnostic as ordinary preparation. The matching optional borrows pass.

Each route ran 322 grouped programs per backend, including 25 checked failures. All 2,576 executions passed across C++, LLVM, the three unified policies and the forced control. The control only executes programs for which it can emit code. Both backends also passed private parameter rollback under each unified policy. The harness checks return status, output and errors, uses Clang ASan and UBSan, and adds ASan to generated LLVM definitions. Direct LLVM instructions do not acquire the C++ frontend's UBSan instrumentation. Leak checking stayed enabled. The native harness disabled ASan's allocation/deallocation mismatch check.

### Scaling and incremental compilation

These grids use multiple type arguments in a single program. Counts sum implementations across independently built programs. The four generic declarations in a program remain shared when the number of substitutions increases.

| Grid | Programs | Applications | Unified bodies | Forced concrete bodies |
|---|---:|---:|---:|---:|
| Values | 64 | 4,096 | 256 | 16,576 |
| Integers | 7 | 343 | 28 | 1,372 |
| Predicates | 8 | 512 | 32 | 2,048 |
| Optional | 20 | 1,000 | 80 | 4,000 |
| String enum widths | 1 | 64 | 4 | 160 |
| Total | 100 | 6,015 | 400 | 24,156 |

All 400 grid executions passed across the two routes and two backends. The [tag grid](../../../compiler/tests/compiler_capabilities/unified_composition/scale.php) combines 255, 256, 257 and 513 cases. It compares exact backing bytes after storing, selecting, projecting and returning values through one set of declarations. Another 240 exploratory runs passed for direct, forwarded and vector operations at those sizes. Both additional visibility policies passed the tag grid. In a repeat of the values grid overlapping a source sync, C++ emission for part896 stopped with a syntax error. Both targets passed that cohort unchanged in isolation. All 128 generated source files matched the first successful unified run byte for byte. The overlap is a possible cause.

The incremental checks compared resident and fresh compilation for 56 edits per policy and backend, 336 comparisons. These include growing and shrinking a string-backed enum in a different unit while the caller and generic body stay unchanged. Another 44 slot edits per backend covered changes in storage, deletion, failed preparation and recovery in PHP, C++, JS and Python units. Python cases use value parameters. The stable ordering of emitted generic definitions prevents equivalent resident and clean builds from differing solely due to discovery order.

### Reference and suspension tests

The [reference generator](../../../compiler/tests/compiler_capabilities/unified_composition/references.php) covers 1,082 cases in 27 applications. The [resumption generator](../../../compiler/tests/compiler_capabilities/unified_composition/resumption.php) covers 261 arithmetic cases and 26 checked failures in 39 applications. Expected arithmetic results come from independent source literals. Both routes passed on C++ and LLVM at `-O0`, `-O2`, `-O3` and `-Os`, giving 1,056 grouped runs including 416 checked failures. These are separate from the generic application matrix.

The same new groups were also run at `-O2` against the Goal 11 snapshot. The table counts grouped programs across both backends. A single failure can prevent later assertions in that group from running.

| Group | Route | Goal 11 passed | Goal 11 emission failed | Goal 11 execution failed | Goal 12 passed |
|---|---|---:|---:|---:|---:|
| References | Unified | 14 | 36 | 4 | 54 |
| References | Forced | 18 | 36 | 0 | 54 |
| Resumption | Unified | 6 | 72 | 0 | 78 |
| Resumption | Forced | 6 | 72 | 0 | 78 |
| Total | Both | 44 | 216 | 4 | 264 |

The four executed failures were the byte and integer receiver-selection checks on C++ and LLVM. These groups deliberately exclude the incompatible widths reported above.

### Default suite and test maintenance

A clean default configuration on the Goal 11 snapshot passed 962/982 tests. The final unfiltered run passed 975/982 tests. Three native tests inherit an include path on this host that interferes with their independent toolchain checks. Removing it globally also breaks unrelated builds that need the supplied C++ headers. A clean scoped replay passed 975/979 in 101.26 s with the normal environment and 3/3 in 2.85 s with that variable removed only for those tests. The combined result is **978/982**. Four failures were present at the start.

* `compiler_style` reports the same 413 findings after stripping line numbers. Streaming PHP token data per file allows the checker to finish within the host's PHP memory limit.
* `generator_parity` reports drift in the default G1 baseline. `runtime_family_contract` finds changed frozen string artifacts. `scalar_contract` cannot find the requested baseline key. This goal does not replace those reference artifacts.

The parser now distinguishes a for-header update from a value-producing indexed update in a nested expression. The focused tests cover prefix and postfix in both directions. Other test repairs cover PHP array echo, optional collection results, provider fixtures missing a dependency, the affected incremental units and the emitted control flow and cleanup labels. The generator test fixtures exclude a dependent result when they omit its boxed provider. No production provider was removed.

## Compilation and execution

The [methods measurements](goal12_methods.csv) and [composition measurements](goal12_composition.csv) compare the two worktrees on dev002, an AMD Ryzen 9 5950X with PHP 8.5.12 and Clang 18.1.3. The tables compare `oldvisible` and `visible`. Both use unified lowering. The CSVs also include shared bodies without caller visibility and a forced specialization control on the older snapshot.

Three rounds produced nine builds, 33 executions and three size inspections per configuration. Each timed workload used 250,000 calls pinned to CPU 6. The build used C++23, libc++, `-O2 -g0`, serial compilation, single-threaded LLD and no LTO, PCH or compilation cache. The runtime archives and driver object were reused. Total wall spans PHP through linking. Lowering and emission are included in PHP. Frontend and backend are cumulative Clang trace times, with the optimizer inside the backend. Link wall includes the driver. A zero frontend entry means that Clang reported no such trace event. Medians need not sum to the total.

Each pair is Goal 11 → Goal 12. Build times are milliseconds.

| Fixture | Backend | PHP | Lower and emit | Frontend | Backend | Optimizer | Link | Native wall | Total wall |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Methods | C++ | 127.02 → 125.55 | 2.96 → 2.90 | 274.65 → 275.62 | 32.15 → 32.34 | 19.88 → 20.00 | 44.23 → 45.78 | 404.34 → 408.75 | 531.36 → 534.64 |
| Methods | LLVM | 120.73 → 126.91 | 2.81 → 2.79 | 23.74 → 23.61 | 24.66 → 24.79 | 13.43 → 13.15 | 49.76 → 49.64 | 157.41 → 155.87 | 283.04 → 284.94 |
| Composition | C++ | 121.21 → 120.96 | 1.83 → 1.80 | 95.17 → 95.96 | 25.28 → 25.40 | 14.55 → 14.70 | 50.17 → 48.08 | 217.12 → 221.51 | 339.48 → 339.35 |
| Composition | LLVM | 122.06 → 121.66 | 1.75 → 1.75 | 0.00 → 0.00 | 23.24 → 23.64 | 12.93 → 13.06 | 48.71 → 46.82 | 113.58 → 112.90 | 232.51 → 230.86 |

| Fixture | Backend | PHP peak bytes | Emitted bytes | Optimized IR bytes | Text bytes | Stripped bytes |
|---|---|---:|---:|---:|---:|---:|
| Methods | C++ | 24121144 → 24181808 | 44847 → 44847 | 35611 → 35599 | 422649 → 422649 | 638976 → 638976 |
| Methods | LLVM | 24266808 → 24334240 | 29989 → 29989 | 20147 → 20129 | 542377 → 542377 | 834968 → 834968 |
| Composition | C++ | 23620520 → 23681376 | 21890 → 21890 | 24681 → 24669 | 422489 → 422489 | 638736 → 638736 |
| Composition | LLVM | 23772232 → 23839424 | 20668 → 20668 | 20132 → 20120 | 425625 → 425625 | 644720 → 644720 |

| Fixture | Median ns per call | C++ | LLVM |
|---|---|---:|---:|
| Methods | constant | 1.095 → 1.12 | 1.337 → 1.337 |
| Methods | read | 1.098 → 1.095 | 1.314 → 1.314 |
| Methods | i8 constant | 1.752 → 1.752 | 1.976 → 1.978 |
| Methods | i64 | 1.753 → 1.752 | 1.972 → 1.971 |
| Methods | u32 | 2.858 → 2.857 | 3.737 → 3.742 |
| Methods | int lookup | 80.066 → 79.98 | 85.71 → 85.785 |
| Methods | branch | 1.758 → 1.752 | 1.971 → 1.972 |
| Methods | string lookup | 110.56 → 110.444 | 115.29 → 115.434 |
| Methods | string output | 109.93 → 109.673 | 111.852 → 111.694 |
| Composition | flag | 1.095 → 1.115 | 1.326 → 1.318 |
| Composition | true arm | 1.095 → 1.095 | 1.553 → 1.533 |
| Composition | replace constant | 1.762 → 1.752 | 1.971 → 1.971 |
| Composition | pair | 1.752 → 1.757 | 1.975 → 1.972 |
| Composition | replace | 1.752 → 1.752 | 1.966 → 1.971 |
| Composition | false arm | 1.752 → 1.752 | 1.976 → 1.971 |
| Composition | bool input | 1.752 → 1.752 | 1.965 → 1.969 |
| Composition | string input | 11.835 → 11.842 | 13.144 → 13.138 |
| Composition | string output | 98.317 → 98.226 | 98.558 → 98.591 |

The largest change in median total build wall was +3.28 ms for methods on C++. PHP peak grew by roughly 59–66 KiB. Neither visible fixture retained hot generic calls. All 108 comparisons of the nine benchmark caller functions in the main object files matched in disassembly, including relocations, across both backends, both fixtures and three rounds. The final linked images differ in function order. Their text and stripped sizes stayed constant. The small raw optimized IR deltas include the different path lengths of the two measurement directories. These are regression controls for existing workloads. They do not measure throughput for newly admitted operations.

## Change inventory

Counts compare the files at the start and end of Goal 12, including new files. A line replacement pairs the shorter side as changed and counts excess lines on the other side as added or removed. Generated applications, archives and raw logs are outside the repository.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and style checker | 262 | 107 | 71 |
| Compiler and generator tests | 770 | 55 | 31 |
| Planning and evidence | 292 | 0 | 0 |

All 51 changed PHP files passed lint. The 80 changed compiler and test files across both uncommitted goals matched the test copy on dev002. The on-demand unified generics, records, collections and callbacks suites passed. ASan initially caught a stale declaration in the [native lifetime harness](../../../compiler/tests/compiler_capabilities/unified_records/lifetime.cpp). It passed three arguments to the four-argument read implementation. The corrected harness supplies separate descriptors for the raw value and checked read and verifies the provider used for acquisition.

The two-hour interval includes compilation, execution and investigation. There were no observable API retries or unexplained intervals over four minutes. The command measurements above exclude time spent in the conversation.

## Reproduction

Use an isolated build under the dev002 home directory. Set `REFERENCE` to an independent copy of the end of Goal 11 including the generated runtime modules. Goal 10 alone cannot provide this reference. Use the same compiler, archive and toolchain paths for both versions.

```bash
mkdir -p "$HOME/tmp"
out=$(mktemp -d "$HOME/tmp/goal12.XXXXXXXX")
export TMPDIR="$out" ASAN_OPTIONS=alloc_dealloc_mismatch=0 XDEBUG_MODE=off
cmake --preset default -DSCPP_ENABLE_JSON=ON -DSCPP_ENABLE_PROCESS=ON -DSCPP_ENABLE_FILESYSTEM=ON
cmake --build --preset default -j24
src=compiler/tests/compiler_capabilities/unified_composition
for policy in shared visible inline; do
    SCPP_GENERIC_VISIBILITY="$policy" bash "$src/run.sh" "$out/$policy"
done
for route in unified 0; do
    for grid in values integers predicates optional tags; do
        options=()
        if [[ $grid != values ]]; then options+=("--$grid"); fi
        SCPP_SHARED_GENERICS="$route" bash "$src/scale.sh" "$out/$grid-$route" "${options[@]}"
    done
    for suite in references resumption; do
        php "$src/$suite.php" "$out/before-$suite-$route"
        SCPP_SHARED_GENERICS="$route" bash "$src/native.sh" "$out/before-$suite-$route" "$REFERENCE/compiler" || echo "Review $suite $route"
    done
done
for suite in $(php "$src/matrix.php" --list); do
    SCPP_SHARED_GENERICS=0 php "$src/matrix.php" "$out/control-$suite" compiler '/.*/' "--$suite"
    SCPP_SHARED_GENERICS=0 bash "$src/native.sh" "$out/control-$suite"
done
for opt in O0 O2 O3 Os; do
    OPT="-$opt" bash "$src/slots.sh" "$out/slots-$opt"
done
bash "$src/diagnose_slots.sh" "$out/conflicts"
for group in generics records callbacks collections; do
    bash "compiler/tests/compiler_capabilities/unified_$group/run.sh"
done
for round in 1 2 3; do
    for fixture in methods composition; do
        python3 -B compiler/tests/compiler_capabilities/unified_generics/measure.py "$out/bench-$fixture-$round" "$REFERENCE" "--$fixture"
    done
done
```

For CTest use a separate clean default configuration with `cmake --preset default`, `cmake --build --preset default -j24` and `ctest --preset default -j24`. The scoped replay used the following two commands.

```bash
ctest --preset default -j24 -E '(initialization_ownership|native_qualification_cache)$'
env -u CPLUS_INCLUDE_PATH ctest --preset default -j3 -R '(initialization_ownership|native_qualification_cache)$'
```
