# B4 audit — safe range transfer for buffer<T>

Doc Status: planning

Baseline `1526eee1e`. [B3 measurements](goal_b3_results.md) · [Storage contract](../../buffer_storage.md) · [Element](../../metaprogramming_contract.md#L150)

## Evidence and scope

B3 implemented a checked scalar loop. At 4,096 bytes the authored C++ / LLVM / handwritten scalar / published clear-and-append costs were 4,791 / 4,522 / 4,811 / 90 ns per pass. The three scalar arms allocated once per 64 passes. Published clear released long storage and the published arm allocated 128 times. The faster published implementation already transfers a range. These results justify measuring bulk transfer. They do not predict the speedup or explain the existing whole-copy gap. Scanning is independent.

Focused PHP-flavor emission probes on both backends used the current single-element operation `dst.construct_next(src.read_initialized(0))`. With two buffer parameters in a generic function, and with two fields of the current generic receiver, both backends emitted a shared definition. With the source drawn from another const generic record parameter, both emitted a concrete method. The ordinary nongeneric B3 record already reads its peer's private field. These were compilation probes, not execution of an unavailable range intrinsic.

## Existing infrastructure and gaps

| Stage | Reuse | Gap |
|---|---|---|
| Parsing and types | [Ordinary intrinsic method binding](../../../compiler/types/vector.php#L59), eight existing methods, receiver mutability and exact element identity | No second buffer operand or range transfer. A source must borrow for the duration of a call. A by-value copy would hide aliasing and allocate. |
| Preparation | [Runtime arguments](../../../compiler/04_analyze/prepare/prepare.php#L3427), [stable storage](../../../compiler/04_analyze/prepare/prepare.php#L3179), field visibility and readonly validation | The scoped field rules do not cover every peer inline record field. A const mask alone does not establish a safe projection. Preserve ordinary reference permissions outside the intrinsic. |
| Shared generics | [Operation discovery](../../../compiler/04_analyze/prepare/element_contract.php#L103) and [layout forwarding](../../../compiler/04_analyze/prepare/record_projection.php#L79) | The recognizer projects fields from this. A buffer-only range operation needs its element layout and two owner locations. Avoid demanding element transport through generic value scratch. Record the separate peer-record fallback. |
| Lowering | [Buffer operations](../../../compiler/05_backend/lowering/element_collections.php#L155) already evaluate operands and select static or forwarded layouts | The current leaf has one index. Carry both owners and three integers explicitly. Keep this a throwing operation with ordinary unwind edges. Do not overload unrelated key, policy or slot fields. |
| Emission | [C++ byte move](../../../compiler/05_backend/emit_cpp/function.php#L829), [LLVM byte move](../../../compiler/05_backend/emit_llvm/packs.php#L38), [header offsets and counters](../../../compiler/05_backend/emit_llvm/sequences.php#L32) | Existing byte-copy instructions do not check two owners or commit a new count. Reuse their transfer mechanism after validation. |
| Storage | [Compact header](../../../compiler/05_backend/native/compact_buffer.hpp#L32), [retained header](../../../runtime/src/sequence/shared_vector_storage.hpp#L55), [range provider](../../../runtime/src/sequence/shared_vector_storage.hpp#L10) | Retained append helpers may grow. The trivial cursor count setter is private infrastructure for trivial values only. Neither is an unrestricted managed commit. Keep both layouts and the native ABI unchanged. |

## Recommended contract for discussion

One synchronous destination method, tentatively `copy_from(destinationIndex, source, sourceIndex, count)`, returns void. Its logical unit is an element. It overwrites existing slots and can extend into spare capacity. It never creates holes, shifts the remaining suffix, shrinks, consumes the source or allocates destination capacity. No separate append, overwrite or self-copy family is needed initially.

1. Select the writable destination, then evaluate arguments once in source order. The source is an exact same-T, nonescaping readonly borrow. Start with stable owners and checked inline projections, including B3's peer field. Reject unsupported temporaries. Observe headers after all argument effects, including growth or replacement. Do not hold an element pointer across argument evaluation.
2. Reject negative inputs. Check destination index at most destination live count, source index at most source live count, count at most source live minus source index, and count at most destination capacity minus destination index. Use full-width inputs before narrowing, multiplying or doing pointer arithmetic. Specify deterministic diagnostic order, reusing buffer index and full errors. A zero count still validates both positions, then returns before touching data.
3. Read as if the source range were snapshotted at the operation boundary, even for the same owner or overlapping ranges in either direction. On success publish `max(oldLive, destinationIndex + count)` once. Preserve all unaffected elements. Acquisition or validation failure changes no destination elements or counts. Earlier argument effects and successful explicit reserve remain observable.
4. For a known bytewise-copyable representation with trivial lifetime, lower to an overlap-safe move using proven physical stride. Do not infer this property from numeric width, source Copyable or matching storage sizes. For a forwarded layout choose the physical path once per range. Validate the provider convention for raw transfer and destruction. Use the retained header's own evidence or the compact layout argument.
5. For managed Element, a safe first implementation copies into aligned inactive temporary storage, with provider rollback on throw. After successful acquisition destroy only overwritten elements, relocate with the nonthrowing provider, account for moved-from lifetimes, free scratch and publish once. A disjoint append into fresh slots can instead copy directly if rollback is guaranteed. The range provider's move leaves moved-from elements live. Keep the two lifetime conventions distinct. Avoid imposing temporary allocation on trivial transfers. Never silently substitute raw copying for missing evidence.

## Application to B3

For a nonempty whole-source append, snapshot the two payload lengths, check headroom including the terminator, reserve and copy `sourceLength + 1` live bytes starting at the destination's old payload length. The previous terminator is overwritten and the source terminator lands at the new end. Self-append overlaps at one byte. Empty input is a no-op because it has no stored terminator. For a partial nonempty range, reserve the final zero as well, transfer only the payload, then construct the zero in the proven spare slot. There is no intervening user call and byte construction cannot throw after the checks. No early truncation is required.

## Proposed stages

1. Settle the semantics and eligibility, update contracts and qualify source binding, field projections, aliasing and ordered effects. Cover exact-type negatives, including unrelated equal-width types.
2. Implement the checked range operation for physically trivial providers in both layouts and emitters. Reuse binder discovery across one, two and three parameters. Check that the ordinary B3 record and generic buffer parameters need no concrete fallback.
3. Qualify managed transfer separately with rollback at each copy position, overlapping managed values, over-alignment, retained handles, live counts and final destruction. If staged separately, avoid publishing unconstrained generic access until all admitted Element providers are safe.
4. Rewrite B3 append in authored code, compare against the original scalar loop, matching handwritten bulk transfer and published strings. Replay alias, incremental, permutation and lifetime checks, inspect optimized IR/assembly, allocation counts, implementation counts, compile time, runtime and sizes. Report peer-record sharing separately.

No new source method, generic constraint or ABI change is authorized by this audit. Defer arbitrary splice, move ranges, raw spans, uninitialized user access, pinning and production string replacement.
