# C8 — Append loops and bulk transfer before string integration

Doc Status: planning

Audit at `b17c0cd1e`. [C8B–C8C measurements](string_c8bc_results.md) · [Storage contract](../../buffer_storage.md) · [B5 range evidence](goal_b5_results.md). Discussion only. No change to source permissions, ABI, SDK or defaults.

## Distinguish the workloads

The [terminated probe](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/inline_bench.phs) generates bytes from an induction variable, appends one zero and scans the result. It has no source range to copy. Its 22-byte LLVM time was 48.54 ns versus 23.71 ns for C8A, and 256 bytes took 328.80 versus 51.77 ns. Those totals include construction, scanning and release. They do not measure a string-to-string append or isolate the cost of the loop.

The [SDK candidate](../../../runtime_next/string/src/storage.phs) still uses a heap-only buffer. Its push reserves, truncates away the old terminator, appends a byte and then a zero. Its append already uses atomic range transfer. A suffix includes the source zero. A partial slice needs a separate zero. The [literal and join bridge](../../../runtime_next/string/bridge.inc) instead copies stable external bytes and assumes 32-bit heap fields. These are three different operations. C8D still needs to update the bridge, capacity arithmetic and bootstrap before testing a real inline SDK.

## Reusable machinery and gaps

| Layer | Reuse | Gap |
|---|---|---|
| Preparation | Exact policy and child binding, conversion, mutability, alias and lifetime restrictions | [borrowed_append_loop](../../../compiler/04_analyze/prepare/prepare.php#L5049) recognizes a specific while loop. No use of append_cursor was found in the active backend. It cannot certify these intrinsic operations. |
| Shared lowering | [structured_for](../../../compiler/05_backend/lowering/structured.php#L217) retains induction, initial value, current limit and body. [Buffer operations](../../../compiler/05_backend/lowering/element_collections.php#L172) already evaluate operands in order and distinguish one-slot construction from range transfer. | A place used as the limit can change. A structured loop alone proves neither trip count nor exclusivity. Establish eligibility before [LLVM flattens it](../../../compiler/05_backend/emit_llvm/structured.php#L30) and before cleanup edges are finalized. |
| C++ | [inline_access](../../../compiler/05_backend/native/inline_buffer.hpp) selects active storage and publishes a complete live prefix. [buffer_range](../../../compiler/05_backend/native/buffer_range.hpp) checks positions, handles overlap, stages managed overwrite and commits growth. | A trivial fitting transfer can still reach a general helper through another call. Keep short checks and copying visible while isolating allocation and rollback. |
| LLVM | [Checked append](../../../compiler/05_backend/emit_llvm/function.php#L62) branches by mode. [Range emission](../../../compiler/05_backend/emit_llvm/sequences.php) already uses memmove for ordinary fitting trivial copies and a helper for large disjoint transfers. | Inline append still selects the active representation and publishes each iteration. A growing transfer can validate twice. Existing private header scratch applies to heap-only owners. It cannot stand in for live inline elements. |
| Generic calls | Child layout, whole-owner descriptor, forwarded storage, and static N/W policy | Symbolic Element alone does not prove a trivial copy. Preserve the existing lifetime provider when the proof is unavailable. Avoid per-type implementations. |

## Focused code generation observations

Local Clang 18.1.3, O2, libc++, no LTO. Used the inline fixture manifest with a disposable ops unit, the existing three benchmark functions and three additional functions receiving writable destination and const source references of type `buffer<byte,23,64>` and integer n. Compared optimized IR from both ordinary emissions. No new timing claim.

| Probe | C++ | Direct LLVM |
|---|---|---|
| Fixed local | Mask and return | Mask and return |
| Read count and first byte | One mode selection in successful assembly | Same |
| Loop from 0 to n appending src[i] | 8 conditional branches in function, 5 stores | 8 conditional branches in function, 4 stores |
| copy_from at destination live count, source start 0 | Calls inline_access::transfer, which calls buffer_range | Direct checked memmove or large disjoint byte helper |
| Same with grow_and_copy_from and minimum n | Same transfer helper | Same fitting path plus scpp_inline64_range on growth |

Branch and store counts are static across the entire optimized function, including failure blocks. They are not per-iteration execution counts. These probes are evidence for testing visibility, not proof that any one instruction causes the measured slowdown.

## Semantic boundaries

- A loop with one spare slot and two input elements commits its first element before the second fails. A checked range operation rejects the whole transfer. Computing a throwing RHS earlier or reporting capacity failure at loop entry can change the first observed error.
- Given a single live 7 and capacity four, three iterations reading index i and appending back to that same owner can succeed by reading newly appended values. A three-element range from the original owner is invalid. Two reference parameters can designate the same owner.
- A negative signed upper bound in a zero-based loop executes no iterations. A negative range length fails. Do not treat either as an unsigned trip count before checking.
- Separate successful reserve remains observable if a later copy fails. Atomic growth instead leaves the initial owner untouched. Preserve both contracts, including zero-length growth, source lifetime and overlap. Never introduce automatic growth into construct_next.
- A terminator is part of the SDK algorithm. Do not teach the buffer about strings or grant an external byte pointer the rights of an independently owned buffer.

## Proposed single goal with a measurement checkpoint

1. **Baseline.** Extend the existing benchmark driver. Separate append, scan, combined workload and a real source-range copy with a caller consuming every produced byte. Compare identical bytes, initial capacity and allocation policy. Include fixed and runtime lengths, 0/1/21/22/23/24/256/4096, fitting heap, promotion, self-copy and distinct owners. Reuse the B5 allocation and distance controls. Report setup separately.
2. **Bulk first.** Test optimizer visibility at the C++ transfer boundary for trivial fitting ranges. Keep shared validation and slow helpers. Inspect the LLVM slow edge for duplicated work. Measure reserve-only frame size separately from combined transfer. Retain the current large-copy heuristic unless new evidence justifies changing it. Checkpoint against C8B–C8C.
3. **Stable append loops.** Derive one optional fact on the existing lowered counted loop. Initially require a private nonescaping owner, trivial slot, one append per iteration, stable induction and bound, nonthrowing independent input, no other observations, no calls, exits, handlers or suspension in the body. Calculate positive trips and compare with capacity minus live without overflow. When proven to fit, select storage once, fill the tail and publish once. If proof fails, leave the original checked loop intact. If a runtime fit guard needs loop duplication, first measure code size against a single loop retaining per-iteration checks. No new syntax, body-name matching, forced global flags or general optimization pass.
4. **Qualification.** Reuse the eligibility, permutation, rollback, private-header and incremental suites. Add negative controls for partial failure visible to catch, throwing input, aliases, a changing bound, self-feeding input and early exits. Check 127/128, both counter widths, managed copies, embedded NUL, high bytes, O0/O2/O3/Os and sanitizers. Inspect emitted and optimized IR, assembly, allocation counts, stack, binary size, compile and execution time, shared counts and the six existing fallbacks. Keep N=0 controls. Review before C8D.

Recommendation: keep general loop-to-copy recognition and a public writable range out of this goal. If ordinary range operations already meet the performance target for SDK workloads, evaluate further loop work independently of the SDK migration.
