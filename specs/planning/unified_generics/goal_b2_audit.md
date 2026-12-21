# B2 — buffer storage with external element evidence

Doc Status: planning

Reference [Goal B](goal_b_results.md), `f5eda0a65`. [Storage contract](../../buffer_storage.md) · [Roadmap](runtime_roadmap.md) · [Results](goal_b2_results.md). This audit proposes an internal representation experiment. No source or production ABI changes.

## Finding

An opaque pointer plus two 32-bit counts works for a string's byte storage. A statically known field can use the byte layout even during destruction in another unit. A generic operation can borrow the caller's physical layout for the duration of a call. A destructor invoked later must have its own way to obtain that evidence. Never retain a call-scoped descriptor in an escaping owner, attach an allocation prefix or use an address registry.

The [existing cross-unit test](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/buffer_lifetime.cpp) proves external destruction for one compact allocation. It does not exercise a compact compiler-emitted owner, growth or exceptional cleanup. It also verifies the retained-layout owner's recursive behavior. Keep the latter as a regression control.

## What changes and what stays

| Boundary | Evidence and proposal |
|---|---|
| Identity and admission | Keep [canonical child resolution](../../../compiler/types/resolution.php#L428), [bound member signatures](../../../compiler/types/vector.php#L58), Element, reference permissions, ordinary evaluation and the eight methods. Only the compiler supplies the layout. |
| Required arguments | [Element preparation](../../../compiler/04_analyze/prepare/element_contract.php#L151) and [header selection](../../../compiler/04_analyze/prepare/element_contract.php#L641) can omit evidence for calls without a slot operand. Re-emitting the two-unit fixture on both backends showed no descriptor for grow, reset_prefix or len. Push receives a value and a slot descriptor. Grow and reset_prefix need new physical requirements propagated through generic calls and methods. Keep len header-only. |
| Slot policy | [Current lowering](../../../compiler/05_backend/lowering/element_collections.php#L138) already selects input conversions and guards. Keep ordinary value versus stored slot distinctions, including widened enum slots. Use one layout operand per storage operation. A generic function may also need its existing logical value descriptor. Do not recover ownership or alignment from width. |
| Lifetime providers | [Generic callbacks](../../../compiler/05_backend/native/generic_storage.hpp#L40) receive their descriptor and can reach children. [Native range operations](../../../runtime/src/sequence/shared_vector_storage.hpp#L17) have no context and use a different move convention. Reuse an existing compatible projection or adapt at the provider boundary. Never cast one descriptor format to the other. The ordinary Element commit callback writes live storage and cannot implement relocation into inactive bytes. |
| Allocation and growth | Reuse [aligned allocation and deallocation](../../../runtime/src/sequence/vector_buffer.hpp#L16), count guards and rollback. Factor dense operations over a borrowed header and layout. The [growth loop](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L101) moves then destroys the old prefix. A consuming relocate already ends lifetimes. Choose one convention per adapter and count each drop once. No buffer growth policy. |
| Locals and calls | [Sequence snapshots](../../../compiler/05_backend/lowering/sequences.php#L759) and [record field initialization](../../../compiler/05_backend/lowering/record_values.php#L97) currently register a bare sequence drop. Preserve the element evidence through initialization, copy, assignment, move, destination return and unwind. Acquire a replacement before releasing the old value. Never shallow-copy a raw owning header. |
| C++ | [Sequence emission](../../../compiler/05_backend/emit_cpp/sequences.php#L22) relies on constructors, assignment and RAII. A raw header loses all three. Reuse [descriptor guards](../../../compiler/05_backend/emit_cpp/function.php#L486) or an equivalent statically bound scope guard. Prefer caller-owned fresh result storage. Publish and disarm exactly once after success. No implicit C++ copy or dependence on return-value optimization. |
| LLVM | [Native layout assertions](../../../compiler/05_backend/emit_llvm/native/packs.cpp#L67) and [header loads](../../../compiler/05_backend/emit_llvm/sequences.php#L62) assume offsets 8/16/20. Compact offsets are 0/8/12 on dev002. Qualify size, alignment, field offsets, stack slots, argument and result storage together. Preserve vector offsets. Reuse [normal and unwind cleanup](../../../compiler/05_backend/emit_llvm/cleanup.php#L28) with explicit evidence. |
| Escaping fields | [Record layouts](../../../compiler/05_backend/lowering/declarations.php#L684) already track sequence elements. Keep buffer identity through physical selection and generate cleanup from the field's resolved layout. Test a field after its factory returns and through existing owner suspension. |
| Whole-value erasure | [Collection descriptors](../../../compiler/types/definition.php#L485) deliberately give sequence zero children. A future compact buffer descriptor could carry a child and share one copy/drop body. No nested implementation is required for this pilot. A plain buffer passed as generic T also crosses this boundary, even without nesting. |

## Physical operation requirements

| Operation | Evidence |
|---|---|
| Empty, count, capacity, move into fresh storage | Header only. Clear the source on transfer. |
| Grow | Bounds, stride, alignment, nonthrowing relocation and deallocation |
| Construct and read | Checked slot and copy construction, with proven direct delivery where safe |
| Replace | Checked live slot, acquisition and commit |
| Truncate and clear | Drop the live suffix, retain allocation |
| Drop, whole copy and assignment | Element lifetime plus allocation policy, including failure rollback |

Make the layout the first hidden operand at layout-dependent boundaries. A static byte layout may disappear entirely after optimization. Cleanup needs the descriptor of the whole buffer or a buffer drop operation bound to its child. Applying byte drop directly to the header would leak the allocation. A local guard can have a cost even when the owner shrinks. Measure generated stack and frame bytes separately.

## Proposed stages

1. **Representation and evidence.** Establish a private experimental build mode with one consistent compact layout for the selected program. Keep baseline production unchanged. Separate buffer and vector physical identity before selecting offsets. Track layout requirements through preparation, forwarding, cache identities and rebuild dependencies. Reject unsupported experimental shapes before emission. Never silently mix layouts for one type.
2. **Checked operations.** Exercise all eight operations first on bytes, then use a managed element such as an existing string to prove copy, relocation and suffix destruction. Use the same lowerer and prepared operands. Test zero capacity, signed bounds, overflow, RHS invalidation and self-copy.
3. **Ownership.** Verify direct and generic references, value parameters, return, assignment, a concrete owning field, partial construction, normal and exceptional release across units. Inject acquisition and allocation failures, verify over-alignment and count live objects. Check erased whole-value use separately. Preserve current production nesting until a later review.
4. **Qualification.** On dev002 compare against Goal B at equal work, including byte and managed cases, layout assertions, sanitizer runs, the existing grouped controls, fresh versus incremental edits, compile cost, optimized calls, stack size, binary size and implementation counts. Confirm no per-owner hidden allocation or recurring per-binding algorithm. Decide on default adoption only after reviewing unsupported shapes.

The next string experiment can use external byte layout, zero inline slots and no allocation for empty storage. A live terminator reduces the 32-bit payload limit by one byte. [Published strings](../../string_slice.md#L103) expose a 24-byte layout and inline behavior. Preserve that boundary while measuring the prototype. Bulk operations, pinning, wide lengths and production string migration are separate decisions.
