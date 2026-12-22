# C8B–C8C — Inline ownership and optimizer visibility

Doc Status: planning

Audit at `2a50e3068`. [C8A measurements](string_c8a_results.md) · [Storage contract](../../buffer_storage.md) · [Production migration](string_c8_audit.md). Discussion only. The existing inline admission gate and SDK selection remain in force.

## What C8A actually established

The zero-inline 16-byte and 24-byte owners execute all eleven operations. Width survives ordinary calls, projections and shared descriptor forwarding. [Physical calculation](../../../compiler/05_backend/lowering/sequence_header.php) can estimate positive extents but executable owners still have a fixed heap header. [Preparation](../../../compiler/types/resolution.php) rejects N > 0. [Canonical applications](../../../compiler/types/definition.php) cache two widths per child. [Substitution](../../../compiler/04_analyze/prepare/generics.php) preserves width alone. [Owner keys](../../../compiler/05_backend/lowering/sequences.php) encode width as a prefix and [places](../../../compiler/05_backend/lowering/scalar_ir.php) also track a wide flag. Removing the diagnostic alone would lose N.

Keep N in canonical identity and through substitution, exact borrowing, record projection, generic calls and incremental fingerprints. Normalize omitted defaults. Intern the two common heap applications cheaply and allocate an indexed collection only for real positive multiplicity. Distinguish the child range provider from the owner's geometry and lifetime. Use one immutable physical plan per resolved owner policy and target, with ordinary compiler property conventions. Generate symbol names from it. Avoid adding another prefix or independent place flag. Reuse shared algorithms and project only needed facts. No user constant-generic engine, stored descriptor pointer or per-T algorithm body.

## Layout findings

Local PHP evaluation of C8A on LP64, in bytes. These are size calculations, not constructed objects.

| T, N | W=32 | W=64 |
|---|---:|---:|
| byte, 0 | 16 | 24 |
| byte, 1 / 4 / 8 / 15 / 23 | 24 | 24 |
| byte, 24 | 32 | 32 |
| byte, 127 | 128 | 128 |
| byte, 128 | 136 | 144 |
| int, 4 | 40 | 40 |
| string, 2 | 56 | 56 |

A compact heap uses all 32 capacity bits. Its separate tag raises the minimum positive owner to 24 bytes after alignment. This corrects the earlier 16-byte estimate for small inline byte buffers. Keep the current formula first. If workloads justify another encoding, a possible 16-byte layout for at most 12 inline bytes uses the final u32 as inline count when ≤ N and heap capacity otherwise. This requires every heap allocation to have capacity > N. It does not cover 15 inline bytes. Defer that complexity.

For buffer<byte,23,64> reserve byte 23 for high bit plus live count in short mode. Heap mode has a clear high bit because of PTRDIFF_MAX. Logical text length is independent. A 22-byte payload plus its zero has live count 23. For owners larger than the heap header the tag lies outside it. Initialize that byte explicitly on every heap activation. For N > 127 specify a separate count offset, padding and alignment, or byte-safe loads. C8A's size and tag alone cannot implement that encoding. Qualify endianness and representation access. Never inspect an inactive member, assume zero bytes construct an inline owner, or retain an interior pointer across owner movement. Check multiplication, alignment rounding and frame limits before allocation.

## Shared composition

A focused local PHP-flavor emission probe with SCPP_COMPACT_BUFFER=1 and SCPP_SHARED_GENERICS=unified used `used<T>(const buffer<T,0,64> &$x)` returning initialized_count and `room<T>(const buffer<T> &$x)` returning capacity. Both C++ and LLVM emitted one shared function each with only receiver and output pointers. No child layout was passed. This is correct for N=0. [Capability discovery](../../../compiler/04_analyze/prepare/element_contract.php) exits early on those methods. For N > 0 with symbolic T the trailing tag can depend on stride and alignment. Request geometry even for count-only operations when it cannot be folded. Forward existing [record providers](../../../compiler/04_analyze/prepare/record_projection.php) through the call graph. Two policies on the same T may reuse its child descriptor but must derive independent owner plans.

Separate three cases.

1. Borrowed owners already have storage. Project the field address from the caller, derive geometry once and reobserve mode after invalidation. All counts N and widths W are static at each use.
2. Concrete owners and containing records need correct offsets, stride, alignment, activation, return slots and destruction. Reuse [field preparation and lowering](../../../compiler/05_backend/lowering/record_values.php) and the existing owner copy/drop/replace/assign hooks. Verify arrays of records, outer relocation and failure after partial field construction.
3. Whole values and generic locals may exceed the [24-byte slot and 2,048-byte frame convention](../../../compiler/04_analyze/prepare/shared_generics.php). [Acquisition](../../../compiler/05_backend/lowering/elements.php) uses descriptor-sized storage only for selected plans. Both [C++](../../../compiler/05_backend/emit_cpp/function.php) and [LLVM](../../../compiler/05_backend/emit_llvm/function.php) already support aligned forwarded storage. Reuse it with checked size, padding and aggregate frame accounting, or use caller destinations. Never silently allocate unbounded stack space or fit a 40-byte owner into a 24-byte slot. Preserve admission gates until every reachable transport is safe. Existing exclusions for nested collections, imported element providers and six fallback transports are separate.

## Operations and lifetime

[Native owner](../../../compiler/05_backend/native/compact_buffer.hpp) and [range operations](../../../compiler/05_backend/native/buffer_range.hpp) already contain the essential acquisition order. Factor storage access and commit from the existing algorithms. A temporary observation contains active data, live, capacity and mode. It is borrowed, cannot escape and does not own cleanup. Evaluate receiver and arguments once in order, then observe both owners. On successful growth reacquire before further access.

| Operations | Reuse and required changes |
|---|---|
| capacity, initialized_count | Resolve mode and counts without touching inactive heap bytes. Empty inline has live 0 and capacity N. |
| read_initialized, replace_initialized, construct_next | Reuse checked index/spare guards, by-value copies and staged replacement. Publish the new live count after construction. A full inline construct still fails until explicit growth. |
| truncate, clear | Destroy the removed live suffix once. Retain the current allocation and mode, including an empty heap. String clear will separately release and restore inline storage in C8D. |
| compare_range, copy_from | Retain exact types, unsigned-byte comparison, validation before addresses, memmove for trivial overlap and managed snapshots. Resolve source and destination independently. |
| grow_to, grow_and_copy_from | Acquire into separate allocation before overwriting inline bytes. Preserve validation order, self-copy and atomic failure. Move unaffected survivors, retire old live elements, free only heap storage, then publish. Explicit prior reserve stays observable. |

Copy constructs only live values, with rollback. Copy assignment can continue staging an independent owner then consuming it. Heap move steals ownership. Inline move relocates live elements into inactive aligned destination slots. Range move leaves moved-from elements live, while consuming descriptor relocation ends their lifetime. Destroy exactly once for each convention. Restore the source to empty inline. Self-move is a no-op. Never duplicate managed inline bytes into an owning scratch header. For a small copy of a previously promoted owner prefer inline storage where the contract permits capacity changes.

## Optimizer and verification

[LLVM private header scratch](../../../compiler/05_backend/emit_llvm/control.php) is valid only for eligible heap-only owners. Wide reserve currently reconstitutes capacity as max(old, requested) and preserves live. That optimization depends on the native reserve contract. Keep both N=0 paths. A trivial element alone is insufficient proof for positive N. Directly expose tag, active address, count, spare checks and successful publication through existing [C++](../../../compiler/05_backend/emit_cpp/sequences.php) and [LLVM](../../../compiler/05_backend/emit_llvm/sequences.php) operations. Avoid reading a heap pointer before mode is established. Resolve once per stable operation, invalidate across mutating calls, growth and exceptional edges. Keep allocation and managed rollback in common helpers. Do not force optimizer flags. SDK client visibility through opaque calls remains a distinct C8D concern.

### Proposed checkpoints

1. **B1** — Contracts, canonical policy, layout encoding, projection requirements, aligned storage and admission diagnostics. Test 0, 1, 23, 127, 128, overflow and over-alignment.
2. **B2** — Inline/heap activation, access, copy, move, reset, destruction, clear, truncate and scalar operations on both backends. Count live managed objects, allocations and releases.
3. **B3** — Range transfer and promotion, including inline self-append, all mode pairs, aliasing RHS, prior reserve, allocation failure and failure at each incoming copy. Empty ranges and invalid positions included.
4. **B4** — Shared calls, record methods, owner-as-Element, locals, results, outer cleanup and incremental edits. Test the same T with different N and W, permutations, and count-only forwarding. Checkpoint before tuning. Report unsupported transports separately.
5. **C1** — Inspect optimized IR and assembly for known short locals, unknown borrowed inputs, loops and promotion. Compare direct access with current heap-only controls. Measure repeated checks, helper calls, stack and object size. Tune only demonstrated losses.
6. **C2** — Replay C8A controls on dev002, C++ and LLVM, O0/O2/O3/Os, sanitizer and failure injection, fresh versus incremental, implementation counts, compile time, runtime, allocations, IR and binary size. Exercise 0/1/21/22/23/24 text payload bytes with a private terminated-byte workload. No production string migration or std::string verdict.

Acceptance includes no allocation for fitting trivial owners, no new mode check for N=0, no unconditional per-element descriptor dispatch for concrete bytes, no new generic fallback for admitted shared controls and correct failure cleanup. A 23-slot exhausted buffer must explicitly grow. The eventual string implementation chooses when to request that growth.
