# RT2 — Sparse storage and P9 production integration

Doc Status: planning

See the [integrated results, limitations and measurements](rt2_results.md).

Production baseline `47a434bd7`. Review [P9](https://github.com/alexstanciu-1/simplecpp/commit/40c89aa62967ff9d7e36dc0b202bb5daedc3305d)
and its parent `bb0217a55`. The P9 commit depends on earlier experimental
changes. Of 41 compiler files changed from the common base `e3b3cc3b9`,
24 also changed in production. Port responsibilities into current code and
retain the original study as a comparison. No wholesale branch merge.

## What the checkpoint proves

The private importer synthesizes flat products of named binder fields.
Repeated and reordered binders work. The producer and consumer are separate
archives. The client exercises local owners, copy, mutation, move, a managed
table nested in a record and exceptional exit. C++ binds the descriptor in
Bound<T>. LLVM emits owner calls and cleanup directly. The harness still
compiles a C++ driver, explicitly links abi.o and pairs like backends.
The exception test observes a throw without checking its identity.
Restoring client source restored both manifest digests. Fourteen
sanitizer-linked checks passed in the study. Raw IR instrumentation was
limited. Repeat these checks in the installed production workflow.

The study's [measurements](https://github.com/alexstanciu-1/simplecpp/blob/40c89aa62967ff9d7e36dc0b202bb5daedc3305d/experiments/sparse_hash/README.md)
use dev002 CPU 18, Clang 18, -O2 and no LTO. These are comparison targets.
The review read the committed code and CSVs without rerunning the study.

| P6 at 4,096 entries, control to combined | C++ | LLVM |
|---|---:|---:|
| Integer replacement, ns | 12.453 → 9.906 | 12.252 → 9.725 |
| Integer hit, ns | 5.186 → 5.227 | 5.232 → 5.198 |
| Integer miss, ns | 4.349 → 4.574 | 4.501 → 4.568 |
| String-key integer insertion, ns | 82.002 → 85.069 | 83.064 → 84.859 |
| Object text, bytes | 6,908 → 7,524 | 5,041 → 5,633 |

P6 used 21 paired rounds with separate guard and replacement controls.
P9 used 15 shuffled rounds per binary. Each cell below gives authored
and separately compiled handwritten descriptor-based C++ ns per live entry.
The test compares equivalent borrowed traversal. The visit fixture alone
requires HashKey on both operands for equality. Values remain Element.

| P9 traversal | C++ / hand | LLVM / hand |
|---|---:|---:|
| Integer pairs, fresh | 3.56 / 3.52 | 3.83 / 3.50 |
| Integer pairs, holes | 3.66 / 3.61 | 3.89 / 3.59 |
| String pairs, fresh | 16.30 / 16.17 | 18.05 / 17.35 |
| String pairs, holes | 16.26 / 16.23 | 17.85 / 17.46 |

## Proposed stages

1. **Physical operations and contracts.** Update [buffer storage](../../buffer_storage.md),
   [publication](../../authored_libraries.md) and [native dependencies](../../native_abi.md)
   before implementation. Keep sparse operations restricted to authorized
   runtime units. Start with a descriptor-free 24-byte LP64 header, two
   pointers and two 32-bit counters. Keep optional seven-bit tags private.
   Qualify 16-lane snapshots against a scalar reference, including boundaries,
   mirrors and bit 63. Recheck original occupancy for every subsequent access.
   Keep probe policy, placement and growth in authored code. Reuse dense
   allocation, staged replacement, relocation and discard. Validate complete
   one-to-one relocation before moving, preserve tags and publish atomically.
   Package physical leaves in the independently built runtime support.
2. **Ownership and descriptor composition.** Reuse prepared storage facts,
   record projections and ordinary cleanup. Replace the study's sparse name
   prefixes and first-method binder inference with explicit physical storage
   and canonical descriptor requirements. Retain offsets and child layouts
   whenever projection requires them, including trivial records. Derive
   offsets from the qualified target layout. Cover whole elements separately
   from member projection. Use scalar, managed, fixed-field, repeated-binder,
   nested and mixed dense/sparse records. Verify copy, self-assignment, move,
   failed acquire, erase, clear, reset, last strong release, normal return and
   unwind with exact errors. Roll back unpublished values without authored
   retirement. Check compiler cleanup in C++ and independent LLVM.

**Checkpoint 1** — Require consistent layouts, lifetime traces, throwing-copy
rollback and a native core without imports of authored symbols. Confirm no
application-dependent C++ is required for the LLVM owner. Record any
unsupported physical family before publication work.

3. **Installed publication and optimization.** Extend the ordinary record
   interface per field using validated descriptor expressions. Preserve
   existing compact32 packages. Validate field roles, order, references,
   layouts, dependencies and pins. Keep private declaration reconstruction
   isolated from consumer permissions. Remove study defines and manual
   linking. Implement the three optimizations below on shared paths.

   - Guard a bounded loop on matching physical providers, with ordinary
     shared fallback. Count executable operations once. P9 measures 145
     against 160. Verify provider identity across archives and retain the
     ordinary path for mismatches. Include policy changes in incremental
     identities. Avoid a general heuristic rollout until measured.
   - Share checked live replacement. Allow overlap-safe direct transfer
     under the same byte-replacement contract as dense storage. Preserve
     acquisition before release for managed values. Avoid duplicating raw
     ABI offsets between emitters.
   - Decide borrowing in preparation and pass the fact to lowering. Require
     stable live storage and trusted synchronous, nonescaping observers.
     Preserve copies for owner mutation, unknown effects, escaping reads
     and observable acquisition or release. Check aliased and sibling calls,
     owner clear, replacement and failure between observation and use.

**Checkpoint 2** — Require all four producer/consumer combinations from
relocated packages, private-access negatives, re-pinned invalid metadata,
unchanged/edit/restore equivalence and zero C++ application compilation
under independent LLVM. Count guarded bodies separately from shared methods,
descriptors and concrete fallbacks.

4. **Qualification.** Keep the unordered table as the consumer fixture.
   Preserve production insertion order, dense vector/hash layouts and
   defaults. Repeat randomized grids, collisions, churn, managed failure,
   sanitizer runs with instrumentation boundaries documented, and core and
   wide default suites. Isolate no-LTO dev002 measurements. Compare guard
   only, direct only, both and control, plus owned and borrowed traversal
   against matched handwritten code for all four key/value profiles with
   fresh tables and holes. Record emitted IR, calls, allocations, code size,
   compilation cost and fallback counts. Compare with 13 shared methods
   and two visit-only methods. Review regressions before enabling wider use.

The [RT2B compact ownership follow-up](../unified_generics/runtime_roadmap.md#independent-core-and-ownership-follow-ups)
is separate. RT2 tests genuine ownership effects against today's ABI first.
