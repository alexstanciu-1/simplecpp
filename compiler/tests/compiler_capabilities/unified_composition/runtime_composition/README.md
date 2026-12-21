# Runtime composition controls

Run from the root of a disposable dev002 copy with the Goal 13 runtime profile (JSON, process and filesystem), PHP 8.5, Clang 18, libc++ and LLD. Use an absolute fresh output directory under the user's home, and a second matching checkout at `d7ac64133` in REF. Generate both compilers with the same native facts. Keep the profile outputs and generated test programs outside Git.

```bash
src=compiler/tests/compiler_capabilities/unified_composition
qa=$src/runtime_composition
export XDEBUG_MODE=off TMPDIR="$out/tmp" ASAN_OPTIONS=alloc_dealloc_mismatch=0
mkdir -p "$TMPDIR"
python3 -B "$qa/inventory.py" "$out/profiles"
php "$qa/nesting.php" "$out/nested"
bash "$src/native.sh" "$out/nested/run"
for opt in O0 O2 O3 Os; do
    OPT=-$opt bash "$qa/append.sh" "$out/append-$opt"
done
bash "$qa/replay.sh" "$out/replay" "$REF"
python3 -B "$src/../unified_generics/measure.py" "$out/destinations" "$REF" --destinations
python3 -B "$src/append_experiment.py" "$out/bench" "$out/destinations" "$REF"
python3 -B "$src/../unified_collections/measure.py" "$out/collections" "$REF"
```

The inventory checks generated publication evidence independently of the active compiler. To repeat the combined-profile emission probes, copy the reference compiler into an isolated copy of the project and replace its compiler/generated directory with profiles/all/compiler. Pass the isolated compiler directory as the second argument to nesting.php. Do not link that profile to the smaller runtime.

The nesting runner keeps expected blockers separate from executable cases. Replay compares the same case IDs and implementation counts against the current columns of the Goal 13 matrix. The append harness wraps the ELF ordinary allocation function in the test executable only, requires exactly one allocation per growth, and checks propagation of a failed allocation. The independent aligned-element case injects throwing copies and counts successful lifetime transitions. The ASan allocation mismatch suppression is for the host libc++abi exception allocator. Bounds, use-after-free and leaks remain checked. The LLVM harness adds address instrumentation to generated definitions. C++ frontend UBSan checks do not automatically apply to direct LLVM instructions.

The paired append benchmark prints JSON per backend and length. Compile fields are PHP wall ms, lowering and emission ms, PHP peak bytes, Clang frontend ms, backend ms, optimizer ms, link ms, native wall ms and total wall ms. Sizes are source, optimized IR, text and stripped bytes. Workload index 6 measures one whole create, append, verify and destroy sequence.

## Goal B

Use the same profile and environment with REF pointing to Goal A at `1621e2b06`. Use a fresh output directory. Run timings after the other jobs have finished.

```bash
bash "$qa/buffer_check.sh" "$out/buffer"
bash "$qa/replay.sh" "$out/regression" "$REF"
python3 -B "$src/../unified_collections/measure.py" "$out/controls" "$REF"
python3 -B "$qa/buffer_bench.py" "$out/dense" "$REF"
```

The check builds a two-unit lifetime test, compares resident and fresh compilations in four flavors, checks rejected inputs, then runs the two-unit authored program under sanitizers. Count definitions in the defining ops unit only. Exclude declarations and caller-visible optimization copies. The benchmark links the emitted operations unit to a separately compiled driver. Compare the direct native sequence with the intrinsic for storage cost. The old vector is a different API with implicit growth.

## Goal B2

Use Goal B at `f5eda0a65` in REF, including tools and runtime with matching publication. Start with SCPP_COMPACT_BUFFER unset. The compact test enables it internally and the benchmark selects it per build. Use fresh output directories. Run the benchmark alone after the other jobs finish.

```bash
bash "$qa/compact_check.sh" "$out/compact"
bash "$qa/buffer_check.sh" "$out/retained"
bash "$qa/replay.sh" "$out/replay" "$REF"
python3 -B "$qa/compact_bench.py" "$out/bench" "$REF"
```

Compare `results.csv`, the per-arm `stack.su` reports and `opt.ll`. The two byte loops distinguish computing a checked byte on every iteration from appending a previously converted byte. All four timings include reserve, fill, scan and release. The managed case also takes a whole copy and clears the original.

## Goal B2.5

Use B2 at `1cf257c0f` in REF. Keep its three matching native archives under `$REF/libs` for the comparison. Run from the project root using the profile above and an empty output directory. Leave the policy unset for the retained controls.

```bash
unset SCPP_COMPACT_BUFFER SCPP_SHARED_GENERICS SCPP_GENERIC_VISIBILITY
mkdir -p "$REF/libs"
cp "$REF"/build/clang/libscpp_{llvm_support,json,runtime}.a "$REF/libs/"
bash "$qa/compact_check.sh" "$out/check"
php "$qa/compact_matrix.php" "$out/matrix"
cp -r "$out/matrix" "$out/matrix-forced"
SCPP_COMPACT_BUFFER=1 bash "$qa/../native.sh" "$out/matrix" >"$out/matrix.log"
SCPP_COMPACT_BUFFER=1 SCPP_SHARED_GENERICS=0 bash "$qa/../native.sh" "$out/matrix-forced" >"$out/matrix-forced.log"
bash "$qa/compact_review.sh" "$out/matrix" >"$out/eligibility.csv"
bash "$qa/buffer_check.sh" "$out/control"
bash "$qa/replay.sh" "$out/regression" "$REF"
python3 -B "$qa/compact_bench.py" "$out/timing" "$REF" --baseline-compact
```

The review checks successful executions, counts shared and concrete definitions in each defining unit and verifies forwarding of the second layout in LLVM. Keep the two generated source trees outside Git. Run timings alone.

For the LLVM placement control, run `python3 -B "$qa/compact_alignment.py" "$out/timing" "$REF"` after the benchmark. This relinks separate copies with the first function aligned to 64 bytes. Check that the four reported offsets match across the two aligned executables before interpreting the comparison.

### Independent buffer forwarding

With the same dev002 profile, use a fresh output directory and the unified compiler. The test runs both backends and the forced control. It checks definitions in the declaring unit and the exact layout set for layout-only calls.

```bash
bash "$qa/permutation_check.sh" "$out/permutations"
```

For the retained regression replay use REF at `1599876d1` with the same publication, compiler, runtime and generator tools. The basic suite now executes the free-function three-binder cases that the reference parser rejected. Only the three declarations of three-parameter records retain the old arity diagnostic.
