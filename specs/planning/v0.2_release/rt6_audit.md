# RT6 — Allocation and physical primitives

Doc Status: planning

Baseline `3e2685a67` after [RT3.7](rt3_7_results.md). Review before implementation. Preserve the [allocation boundary](../../native_abi.md#allocation-and-call-boundaries) and [RT2B lifetime rules](../../ownership_slice.md#physical-ownership). Production ownership policy and representations stay unchanged through RT6.

## What needs to converge

| Consumer | Current behavior | Proposed boundary |
|---|---|---|
| [Private services](../../../runtime_next/metadata/core.json) | The malloc/free probe allocates and immediately releases 64 bytes. | Qualify a fixed matched provider for retained and aligned blocks. Keep the probe distinct from producer and consumer evidence. |
| [Dense storage](../../../compiler/05_backend/native/compact_buffer.hpp) | Checked element count and byte multiplication, ordinary and aligned new/delete. Inline spill reuses this path. | Keep growth, capacity and element lifetime in their current owners. Share only block acquisition and disposal. |
| [Sparse storage](../../../compiler/05_backend/native/sparse_owner.hpp) | Separate control array and payload. The first allocation must survive or roll back if the second fails. | Keep both allocations and prove exact release counts on each failure edge. |
| [Exact owners](../../../compiler/05_backend/native/exact_owner.hpp) | Co-allocated header and payload. Final weak disposal receives only the header. | Preserve supported alignments. Widen them only when release evidence survives the last weak reference. |
| [Other owners](../../../compiler/05_backend/native/owner_support.hpp) | Descriptor-backed controls and separate payloads coexist. | Track each allocation independently. Preserve provider-owned and foreign disposal callbacks. |
| [LLVM imports](../../../compiler/05_backend/emit_llvm/owner_fast_paths.json) | Optimizer-visible operations include direct native deletion. | Regenerate affected bodies or withhold them until paired disposal is proven. Check cached and fallback paths. |

## Proposed stages

1. **RT6.1** Update contracts first. Trace actual symbols from SDK build through installed clients. Qualify a fixed provider through private metadata and preserve existing ordinary and aligned allocation semantics. Check alignment, sizes, padding and overflow before publication. Keep empty buffer storage allocation-free, bootstrap failures independent of language strings and valid disposal nonthrowing. Classify foreign, platform and compatibility allocations separately.
2. **RT6.2** Migrate dense, inline spill and sparse allocation. Retain the current layouts, growth policies, initialization counts, descriptor operations and rollback order.

**Checkpoint 1** — Instrument the provider in tests. Verify paired calls, empty storage, over-aligned elements, overflow, first and second allocation failures, unchanged destinations and initialized resource counts on both backends. Compare with RT3.7 before extending ownership.

3. **RT6.3** Route eligible owner storage through the same provider. Keep one disposal obligation per block across aliases. Reuse prepared factory guards, projections, rollback and completed destruction. Update optimizer imports and package identity together. Test provider changes against cached objects and installed SDKs.

**Checkpoint 2** — Require RT2B equivalence for exact and escaping owners, unique transfer, upcasts, reentrancy, failed construction and surviving observers. Inspect optimized LLVM and linked symbols for mismatched release. Review the retained-block interface and identify the pre-rollback edge before handing an isolated prototype to O3.1.

4. **RT6.4** Prove the physical interface in isolation with a managed payload, qualified 32-bit header fields at offsets 0 and 4, checked aligned payload projection and a checked `buffer<uint32>` observation store. Keep the pool explicit and thread-confined. Check unfinished lock, expiry before field rollback or destructor callbacks, pool growth during teardown, expired copies and address reuse. Verify that expired operations never consume the old owner address. Record any missing lifecycle edge for review before changing production ownership.

Run C++ and LLVM on dev002, including source and installed clients, ordinary and threaded LLVM, clean/incremental equivalence, sanitizers and isolated allocation and timing measurements. Preserve LLVM application independence. Report physical layout, provider coverage, remaining native calls and any unresolved ownership obligations.

## Constructor failure checkpoint

The O3 preflight observed an admitted `weak($this)` on both RT2B backends. On a constructor throw, local cleanup ran first, then ranked member rollback, then the outer factory guard. Both callback locks failed and the previous assignment destination survived. Preserve this trace. An unfinished owner must remain unobservable throughout local unwind. For the indexed prototype, expire the observation before the first ranked member cleanup. The outer factory catch is too late. If explicit expiry must also precede local cleanup, qualify the earlier protected-body unwind edge separately. A failed lock alone cannot distinguish an unfinished owner from an expired slot.

## Decisions carried into RT7

The independent optimization branch recorded O7 at `089bac057` and O8 at `9d7a2389b`.

- O7 separated relative-address sensitivity in immediate copies from trimming and page faults in batches. Across 128 live 4 KiB copies, default glibc retained 128 KiB after drop, raised trim retained 512 KiB and jemalloc retained 644 KiB. Keep allocator defaults unchanged.
- O8 observed two allocations of 56 and 8 bytes on each emitted path against one 8-byte allocation in the exact trivial native control. Timing includes helper visibility. Review pointer-only closed exact unique owners separately from upcasts and erased values. Require proof of the distinct incomplete and completed cleanup paths.
- Use the [indexed observation candidate](../runtime_optimizations/o3_weak_pool.md) for the independent comparison. Keep counting, expiration, free-list policy and publication in authored runtime code. Preserve RT2B as the production reference pending review.

No public raw addresses, allocator selection API, general atomics, new native ownership algorithm or production weak-handle ABI change is proposed for RT6.
