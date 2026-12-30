# Runtime optimization track

Doc Status: planning

Use the [side-chat handoff](handoff.md) to start. The main track owns the
[RT roadmap](../unified_generics/runtime_roadmap.md#component-consolidation),
contracts, ABI, defaults and integration. This track owns measurements, experiments,
regression tests and proposed implementation commits. The initial code baseline
is `6812a4c23`. The two tracks share a planning-only checkpoint after this baseline.
Record the actual baseline SHA for each comparison. Keep one active investigation
at a time unless experiments are independent.

| ID | Status | Investigation and exit evidence |
|---|---|---|
| O1 | First audit | Reproduce LLVM string-key insertion on the [RT2 sparse fixture](../v0.2_release/rt2_results.md). Separate guard, direct replacement, borrowing and code layout. Check integer controls and production ordered hash independently. |
| O2 | Open | Inspect residual ownership allocation and drop calls against [RT2B](../v0.2_release/rt2b_results.md). Compare opaque and visible helpers, final and non-final release, binary size and compile cost. Inlining is optional. |
| O3 | Review first | Measure expired weak retention and compare the candidate layouts below. Coordinate with RT6 and RT7. |
| O4 | Open | Compare authored string with Clang-built std::string. Include inline/heap thresholds, embedded NUL, growth, copying, concatenation and scans. Match semantics and report allocations. Coordinate with RT3. |
| O5 | Open | Measure descriptor forwarding, physical width and optimizer visibility through nested generic calls. Count bodies, adapters and IR growth separately. |
| O6 | Open | Profile compile wall time, peak memory, emitted bytes and optimization work. Separate frontend, native, SDK and incremental costs. |
| O7 | Review first | Compare allocation sizes, rounding, reuse, fragmentation and peak resident memory. Coordinate any allocator or ABI decision with RT6. |
| O8 | Review first | Evaluate pointer-only unique storage with observable payload addresses, moves, exceptional cleanup, final release and erased boundaries. Coordinate with RT7. |
| O9 | Open | Profile [R2-2 synchronous returns](#o9-runtime-2-synchronous-returns) with unchanged tags and ownership. |

## O9 Runtime 2 synchronous returns

[Results](../v0.2_release/runtime_2_r22_results.md) · [Raw summary](../benchmarks/runtime_2_returns/r22.csv).
The standalone dev002 LLVM models compare the earlier high-bit pair against
the four-tag layout with a zero test for single-success signatures. No-failure
medians in ns per iteration changed from 7.51 to 8.16 for a split eight-call
chain, 1.33 to 1.55 for split cleanup and 1.40 to 1.53 for split generic
delivery. Visible result and nullable-result probes changed from 0.76 to
0.94 and 0.78 to 0.99. These include synthetic packing and checksum work.

Reproduce with emitted programs as each surface qualifies. Separate placement,
register pressure and residual calls from alternative encoding and decoding.
Measure success, rare and frequent failures, IR, assembly, text size and build
cost. Retain the recovered visible chain (~0.46 ns), exact release and ordinary
failed-result behavior. Keep ABI changes subject to review.

## O3 weak retention

The [current contract](../../ownership_slice.md#physical-ownership) uses one
control pointer per ordinary weak slot. In RT2B an expired weak observer kept
136 requested bytes for a 128-byte inline payload. Final strong release already
destroys owned resources. Measure the retained allocation separately.

The [RT7 candidate and O3 handoff](o3_weak_pool.md) define the four arms.
The preferred weak handle carries the owner pointer and a 32-bit pool
position. Policy B preserves the implicit hold until teardown completes.
Benchmark independently and review ABI consequences before production use.

## Coordination and evidence

- Work in the optimization worktree only. Keep experiments isolated from shared
  compiler and runtime files until the scope is agreed. Use distinct build trees,
  SDK publications and disposable directories under /home/alex-ai/tmp/ on dev002.
- Coordinate benchmark windows with the main track. Check machine load before
  measurements. Never run authoritative timings alongside either track's builds,
  suites or benchmarks. Keep the WSL checkout as the source of truth.
- Record baseline and candidate commits, compiler and flags, hardware, allocator,
  inputs, seeds, warmup, sample distribution, checksums and reproduction commands.
  Run sustained work only on dev002. Use both C++ and LLVM. Run sanitizers and
  allocation instrumentation separately from timing. Check optimized IR and assembly.
- Preserve source permissions, evaluation order, lifetime, checked failures,
  insertion order, backend equivalence and ordinary LLVM application independence.
  Validate clean versus incremental builds where emitted code or SDKs change.
  Prefer small permanent correctness tests. Keep generated builds out of Git.
- Post results and commit IDs to the coordinator for review. Keep neutral and
  negative findings. Synchronize only from agreed checkpoints. The coordinator
  reviews the diff and integrates approved commits before release integration.

## Main-track disposition after RT6

- **O4** keeps RT3.7 bulk append and fresh snapshots. Recheck the strstr length hoist first in a future matched run. Track single-byte str_replace, copy/overwrite, ASCII case overwrite, default trim and CSV RHS hoisting independently. Managed result delivery and private checked writer access still need compiler and contract review.
- **O5** keeps the visibility threshold at four pending application evidence.
- **O6** is queued for integration review. The phase audit at `1ea8014f8` found that publishing the base and decorated string header separately invalidated scratch objects on unchanged builds. The disposable candidate at `e537731fa` composes the header in memory and writes it once when bytes differ. In two reversed-order pairs per backend on dev002, fresh C++ publication took 15.72 → 15.57 s and LLVM 13.85 → 13.78 s. Repeat publication took 12.72 → 5.37 s and 10.93 → 5.36 s respectively. Scratch object rewrites fell from 46 and 28 to six each. Fresh installed bytes and pins matched (92 and 95 files), as did plain SDKs (24 each). A real definition edit changed the pin and rebuilt the affected objects. Restoration selected the original pin and preserved published archive timestamps. Repeat these checks in production integration.
- **O8** hands evidence at `9d7a2389b` to [RT7A](../v0.2_release/rt7_audit.md#recommended-sequence). The trivial pointer-only native control measured 11.437 ns against current C++ 21.620 ns and LLVM 28.796 ns. RT7A owns compiler emission and integrated verification. The control does not establish a production speedup.

### O8 follow-up — LLVM allocation visibility

[RT7A measurements](../v0.2_release/rt7a_results.md) show one eight-byte allocation on all three arms. LLVM still takes 16.275 ns versus 11.524 ns for emitted C++ and 11.661 ns for the native control. Its optimized kernel calls `scpp_owner_direct_value` and tests the returned pointer. Investigate these costs separately with the same opaque observer, ordinary Clang and the existing import mechanism. Verify the provider's non-null-on-success guarantee before exploiting it. Preserve allocation failure, moved-from checks, release alignment, ABI fallback and rollback. Compare IR, assembly, code size and compile cost. No forced flags or changes to production defaults. Deferred independently of RT7B.
