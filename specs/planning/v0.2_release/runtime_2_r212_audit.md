# R2-12 · Shared temporary owners, protected delivery and wide snapshots

Doc Status: planning

Baseline `eb1848ea7` on codex/runtime-migration. Discussion proposal only. [R2-11 results](runtime_2_r211_results.md) · [Storage](../../buffer_storage.md#runtime-2-composed-physical-elements) · [Protected returns](../../exceptions_v0_2.md)

## Local evidence

Eleven focused Runtime 2 builds in the isolated R2-11 installation. Counted LLVM definitions before optimization across all generated units. Each ordinary consumer was called with int and string. The probe factory was the existing [wrap](../../../runtime_2/factory_checks.py). These are implementation counts, not counts of lightweight bindings or machine-code copies.

| Source shape | Result | Concrete generic definitions |
|---|---|---:|
| Return wrap<T>($x)[0] | 7ok, shared wrap | 2 |
| Return wrap<T>($x)->at(0) | 7ok, shared wrap | 2 |
| Save wrap in a local then index | 7ok, shared wrap | 2 |
| Local vector literal then index | 7ok | 2 |
| Select vector then clear source in finally | Count 1 | 1 |
| Empty finally around return | Count 1 | 1 |
| Division failure in finally | Exit 1, division_by_zero | 1 |
| Append inside try, return after finally | Count 2 | 1 |
| Wrap string-only inline record, 24 bytes | abc | 0 |
| Add one integer field, 32 bytes | abc | 1 |
| Add three integer fields, 48 bytes | abc | 1 |

All observed outputs matched. The fallbacks preserve behavior for these cases. No timing claims or new source permissions.

## Where the decisions diverge

1. **Intermediate owners.** [Projection selection](../../../compiler/04_analyze/prepare/record_projection.php#L411) starts from receiver, signature and parameter shapes. A plain T to T consumer can have an applied owner only inside its body. [Body binders](../../../compiler/04_analyze/prepare/record_projection.php#L435) derive children from the signature and reserve result for a returned collection. [Construction](../../../compiler/04_analyze/prepare/record_projection.php#L201) and [forwarding](../../../compiler/04_analyze/prepare/record_projection.php#L295) tie init to that result. [Local observation](../../../compiler/04_analyze/prepare/element_contract.php#L391) repeats the requirement even when the owner never escapes. [Field projection](../../../compiler/05_backend/lowering/field_places.php#L84) already retains a temporary through a read, but forward_places passes a literal init provider. The renderer also gates compact construction on that spelling. Record prepared owner demands independently of the function result. Map each demanded applied shape through the existing canonical substitution and call graph. Include dependencies, incremental invalidation and distinct symbolic binders. Never infer equality from a concrete call. Reuse prepared collection calls and the guarded owner for index, method and local forms.
2. **Protected delivery.** [Admission](../../../compiler/04_analyze/prepare/element_contract.php#L375) excludes a handler-free try whenever the result binder exists, even when no return crosses it. Use protected completion first. [Finalizer frames](../../../compiler/05_backend/lowering/handlers.php#L232) already handle reasons, nested replay and overriding failure. Shared element signatures can be physically void with an output address. The current saved-result decision uses the void bit, and [shared returns](../../../compiler/05_backend/lowering/returns.php#L35) normally write straight to out. Preserve semantic result duties independently. Save into private storage before finally, copy observable locals, transfer only proven dead sources, publish once after the outermost successful replay. Use an initialized empty compact owner and its ordinary descriptor guard when available. Ensure acquisition failure leaves it empty. Otherwise support conditional descriptor cleanup explicitly. [LLVM 2](../../../compiler/05_backend/emit_llvm_2/ownership.php#L186) currently rejects present-guarded cleanup. Keep unrelated catch and suspension support separate.
3. **Snapshot extent.** [Qualification](../../../compiler/04_analyze/prepare/record_projection.php#L349) checks recorded demands on initializer-bearing plans. [Shared plans](../../../compiler/04_analyze/prepare/shared_generics.php#L149) also propagate a broad fixed-scratch flag. [LLVM 2](../../../compiler/05_backend/emit_llvm_2/descriptors.php#L24) can apply this to every projected argument. [Element places](../../../compiler/05_backend/emit_llvm_2/renderer.php#L145) reserve 24 bytes aligned to eight. Propagate actual temporary requirements per place and binder, including non-factory consumers, through every forwarding edge. Keep 24-byte fixed places for proven small temporaries. For wider qualified copies use descriptor-sized, entry-only aligned storage within the existing 2,048-byte shared temporary budget. Charge all simultaneously reserved places, including padding and pending owners. Qualify against actual emitted reservations, never an optimistic branch maximum. No per-iteration stack growth, heap fallback or extra runtime allocation failures. Caller-owned outputs and borrows do not consume scratch by themselves. Preserve safe typed fallback or rejection outside the budget. The [existing wide whole-value rejection](../../../runtime_2/vector_checks.py#L267) is separate evidence. Review its scope before changing that oracle.

## Proposed checkpoints

1. Establish per-owner and temporary requirements, then share immediate and local consumers. **Checkpoint one** requires two independent factories, reordered binders, mixed types, a failed read and one producer and consumer definition each. Check retained ownership and early cleanup.
2. Support protected returns with saved owners, followed by bounded wide snapshots. **Checkpoint two** requires nested finally, source mutation, failure before and after selection, old destination preservation, final release and partial acquisition rollback. Exercise 24/32/48 bytes, combined frame limits and aliasing.
3. Finish with isolated Runtime 2 verification on dev002, sanitizer and failure injection, provider edits and recovery versus clean IR, binding and implementation counts, stack measurements and the R2-11 controls. Leave production defaults, descriptor ABI and generic inlining policy unchanged. No general generic rewrite or C++ dependency.
