# RT7 — Compact ownership with a weak observation pool

Doc Status: planning

Preferred RT7 candidate, pending independent O3 comparison with
[RT2B](../v0.2_release/rt2b_results.md). This is the O3 side-chat brief.
It supersedes earlier layout sketches. The [ownership contract](../../ownership_slice.md#physical-ownership)
and production ABI remain unchanged. Review results before integrating any change.

## Preferred layout

Illustrative LP64 physical shapes only. The first pointer of Weak addresses
the control, whose first word is the strong count. The second field is an
index into a stable pool. No pointer to a slot is stored in this variant.

```cpp
template<class T> struct Control {
    uint32_t strong_count;
    uint32_t weak_pos;
    T payload;
};
template<class T> struct Shared { Control<T>* ptr; };
template<class T> struct Weak { Control<T>* ptr; uint32_t weak_pos; };
```

Replace the inline weak count with the position. Keep the extra immutable
descriptor pointer for dynamic or erased owners. Target an 8-byte shared
handle, an 8-byte exact or 16-byte dynamic header before alignment, a
16-byte weak handle including padding and one packed 4-byte observation
slot per observed allocation. With N surviving handles to one live observed
object the extra logical storage over RT2B is 8N + 4 bytes, before pool costs.
Report real strides, padding, alignment, page slack and allocator rounding.

## Lifetime policy B

- Reserve position zero for no observation. Empty weak handles have no slot.
  Allocate on first observation and publish the position only after successful
  initialization. All aliases find the same slot through the owner. A failed
  acquisition must leave prior ownership and the destination intact.
- In the preferred slot pack an expiration bit and a checked 31-bit count.
  Include one implicit owner hold plus one per explicit observer. Keep the
  implicit hold even after every explicit observer disappears. Re-observation
  reuses that slot. Check count and index exhaustion before mutation. With
  the hold present at most 2^31 − 2 explicit observers fit. Report the change
  in representable range and first-observation failure policy for review.
- A lock first checks the stable slot. Never read the owner address or strong
  count from an expired observation. A live slot alone cannot authorize locking
  an unfinished object. Preserve the existing publication gate and checked
  strong increment. On failed construction expire any published observations
  before rollback, release only initialized resources and prevent resurrection.
- At zero strong count, save the position and synchronously expire the slot
  before invoking destruction. Keep the implicit hold through nested destruction,
  deallocate the whole owner immediately after teardown and then release the
  hold using the saved position. Never read the freed header. The zero-position
  path skips pool operations. Only recycle after the final observation release.
- Preserve empty versus expired behavior. Never depend on comparing, copying
  or dereferencing a stale pointer for expired handles. Prove safe expired
  copy, move, reset and identity under both backends. Exercise address reuse,
  reentrant final release and pool growth during destruction. Keep slot
  identities stable across page growth and the pool available through final
  cleanup. Only free-list maintenance and eligible page reclamation may be
  deferred. Keep ordinary ownership thread-confined. No new atomic policy.

## O3 comparison

| Arm | Weak handle on LP64 | Observation state | Purpose |
|---|---|---|---|
| O3.0 | Existing 8-byte RT2B control pointer | Existing inline counts | Unchanged production reference with retained co-allocation |
| O3.1 | Owner pointer + uint32 position, 16 bytes | Packed 4-byte slot | Preferred candidate |
| O3.2 | Stable slot pointer, 8 bytes | Nullable owner pointer and checked count, typically 16 bytes with padding | Avoid stale owner addresses in weak handles |
| O3.3 | uint32 position, 4 bytes before enclosing padding | Same owner-bearing slot as O3.2 | Isolate lookup cost and handle density |

All pooled arms use the same owner-side index, lazy allocation and policy B.
For owner-bearing slots clear the owner address on expiry. An index alone and
a count-only slot cannot recover a live owner. Use stable pages for the pointer
arm. Never replace the ordered production hash or alter RT2B to simulate a win.

## Instructions to the optimization chat

1. Finish O2 first. Work in simple_cpp_04_opt on codex/runtime-optimizations.
   Record the exact RT2B reference, O2 status and toolchain. Pin the same
   allocation visibility and optimization settings across comparable arms.
   If O2 changes visibility, keep the original RT2B result as a separate control.
2. Start with a feasibility audit of bootstrap-safe Simple C++ support code,
   checked storage, observation state, allocation and descriptor operations.
   Reuse existing compiler mechanisms. No new handwritten C++ ownership
   implementation. A driver may measure real operations. If primitives are
   missing, document the minimum RT6 requirements and continue independent
   probes. Label simulations separately and never treat them as production
   measurements. Discuss new intrinsics, ABI or permission changes first.
3. Build isolated prototypes only. Check last release through another alias,
   self-weak construction and rollback, failed first observation, overflow,
   expired copy and lock, observer churn, reentrancy, address and slot reuse,
   managed payload release, dynamic dispatch, collections and module boundaries.
   Verify traces, exact disposal counts, failure behavior and sanitizers before
   timing. State which cases the prototype cannot actually exercise.
4. Use a disposable directory under /home/alex-ai/tmp/ on dev002. Coordinate
   an isolated timing window. Compare C++ and LLVM with matched inputs, warmup,
   shuffled repeated rounds, checksums and separate instrumentation. Include
   zero observers, first and repeated creation, zero then renewed observers,
   many observers, live and failed locks, final and non-final release, cold and
   warm pages, long-lived expired weak maps and caches. Include 8-, 24-, 128-byte
   and large payloads, different alignments and heap-backed fields.
5. Report handle and record sizes, allocations, requested and usable bytes,
   resident pool footprint including empty pages, retention after expiry,
   throughput, tail latency, IR and assembly, code size and compilation cost.
   Separate shared-only overhead from weak-heavy gains. Report ABI consequences
   for records, descriptors, generated adapters, archives and SDK pins.
   Commit reproducible evidence locally and return the SHA and recommendation
   for review. Keep production defaults and integration branches unchanged.
