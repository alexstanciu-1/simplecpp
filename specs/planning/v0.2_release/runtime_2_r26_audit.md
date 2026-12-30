# R2-6 physical Element capabilities and descriptor forwarding

Doc Status: planning

Baseline `f15cf5c5f`. Discussion only. [R2-5 results](runtime_2_r25_results.md) · [Generic contract](../../metaprogramming_contract.md#L56) · [Dense storage](../../buffer_storage.md#L280).

## Evidence from the staged compiler

Focused local PHS probes used the verified R2-5 staged compiler, freshly published catalog and private text provider. A diagnostic hook in a disposable copy observed the lowered unit before the new renderer. The reference renderer and previous runtimes were absent. No shared generic case below executed successfully. The concrete cases are deliberately counted separately.

| Probe | Lowered evidence |
|---|---|
| Uncalled identity, scalar main | Prints 9. No shared demand. |
| One identity called with byte and string | One algorithm and two calls with element_u8 and element_string. One lowered element copy and exit in the body. |
| Ignore a const T reference and return 1 | No physical arguments. A fixed result still needs shared delivery. |
| Observe count on a borrowed heap buffer, then separately on an inline wide buffer | Zero projections for heap, one buffer layout for inline. The symbolic leaf alone cannot establish that a descriptor was passed. |
| Push a byte or read the first string | Each requested buffer, element and stride projections. The concrete element and stride entries can refer to the same physical provider. |
| Relay to put in C,A,B order | One put and one relay. The forwarded triples select positions 2,0,1. The relay has nine named projections for three binders. Concrete test used byte,string,string. Distinct formal parameters do not imply distinct physical representations. |
| Copy a range between borrowed string buffers | One layout projection and a lowered buffer range. No need for a second copy algorithm. |
| Applied Box with a string buffer field | Direct field operations print ok. An authored add method selects a shared body with element, layout, stride and an optional transfer argument. |
| Generic local buffer, both zero and two inline slots | Calling with string and byte prints ok1 in each program via two concrete generic functions, zero shared bodies. An ordinary local T alone can take the shared route. |
| Identity of a whole buffer | Requests element_compact_string, distinct from its child element_string. |
| Exported Element identity | Stops at the shared renderer gate before packaging. The library header format has additional independent restrictions. |

The [renderer](../../../compiler/05_backend/emit_llvm_2/renderer.php#L40) rejects any shared plans, operations, descriptors, imports or record providers. Running ordinary service validation in isolation first reports storage:element. The traces also request extended-signature and generic-storage. Enabling all three as broad permissions would conceal unsupported cases. [Requirement discovery](../../../compiler/05_backend/lowering/requirements.php#L96) currently groups shared signatures with async, callbacks and native signatures. Split the demand precisely. Check whether concrete element obligations exist even for an import-only or buffer-only use.

## Reuse and boundaries

- Preserve the existing semantic capability mask and Element implications. [Physical qualification](../../../compiler/04_analyze/prepare/element_provider.php), [projection plans](../../../compiler/04_analyze/prepare/shared_generics.php#L86) and [buffer demand rules](../../../compiler/04_analyze/prepare/element_contract.php#L160) already separate whole-value needs from header and slot operations. Check type eligibility independently from target support. Avoid changing default constraints.
- [Binding](../../../compiler/05_backend/lowering/scalar_ir.php#L452) already distinguishes concrete arguments from forwarded names. [Body lowering](../../../compiler/05_backend/lowering/elements.php#L208) uses ordinary function bodies, planned snapshots and descriptor drops. [Publication](../../../compiler/05_backend/lowering/publication.php#L337) lowers an owner once and shares immutable instructions. [Unit collection](../../../compiler/05_backend/lowering/structured.php#L125) skips buffer-prefixed providers when interning static descriptors. Account for them explicitly in R2, including calls with no value projection.
- [Mine the old emitter](../../../compiler/05_backend/emit_llvm/unit.php#L320) for symbol ownership, ordered physical arguments, declarations, caller visibility and fixed input transport. [Mine the old function emitter](../../../compiler/05_backend/emit_llvm/function.php#L533) for normalization, scoped slot addressing and descriptor operations. Its void calls, exception machinery and native text callbacks cannot directly implement R2 tagged failure. Keep the existing R2 return planner, edge cleanup and provider publication.
- [Managed operations](../../../compiler/05_backend/emit_llvm_2/managed.php) currently qualify one nontrivial child. Byte copies, slot loads, stores and windows assume width one. The range code consumes bytewise-relocatable representations and reports allocation failure. Other managed providers may require distinct relocation, private rollback, published destruction or an owned failure word. Do not equate trivial copy with safe relocation. Reuse existing layout facts and allocation limits. Keep static operations direct.
- [Generic library headers](../../../compiler/types/library_generic.php#L84) already describe restricted whole-value exports. They exclude collection shapes, record projections, writes and buffer operations. Distinguish sharing inside a module from shipping an open generic ABI. No claim that every semantic Element can cross a new export boundary yet.

## Proposed four stages

1. **Physical evidence and scalar breadth.** Use the target catalog and existing slot facts to bind stride, alignment, canonical value transport, fresh copy, relocation, replacement, retirement and rollback. Qualify byte, ordinary int, bool, float and string where already published and physically proven. Keep explicit width conversions and existing module restrictions. Gate missing operations precisely. Retain direct static calls and byte-only fast paths. Checkpoint 1 requires static operation and failure matrices with unchanged R2-5 allocation behavior.
2. **Shared calling convention.** Consume the existing ordered plan and forward its symbolic projections through the normal renderer. Reuse immutable physical providers for repeated projections. Keep the existing role order initially. Do not deduplicate two binders based on concrete type equality. Supply borrowed addresses, bounded independent snapshots and fresh results as required, using the R2 tagged failure protocol. Test address-only borrowing, ignored inputs, by-value locals, fixed and managed results, failure inside a relay and multiple source units. Checkpoint 2 requires one owned body per declaration and zero concrete fallbacks for these fixtures.
3. **Dense operations and methods.** Use shared checked buffer operations for abstract slots, constant owner policy and resolved physical element geometry. Exercise one, two and three arguments, successive permutations, record plus method binders, mixed widths and repeated types. Check that actual slot addresses and live counts survive growth and source mutation. Qualify bounded local buffers where the planner can prove storage, starting with the fixed header. Count unresolved local inline shapes separately. Never silently clone a body to satisfy the shared qualification.
4. **Integration.** Group permanent probes. Verify signatures, child ordering, cross-unit change and recovery, removal of last use, sanitizer and allocation faults, optimized IR, assembly, compile time, memory, object size and matched static versus shared performance on dev002. Count source-owned definitions, visible copies, data descriptors, helper bodies, concrete generic instances and unsupported programs separately. Preserve installed ordinary library consumption. Review the generic export ABI separately before publishing it.

## Decisions for discussion

Prefer sharing within a compilation first. Keep external generic packaging separate until its descriptor and failure contracts are qualified. Preserve the existing logical projection list for now. Consider reducing actual pointer arguments only after measuring. Accept generalization of existing published scalars and canonical string for this goal. Keep arbitrary record elements, nested collection values, general Integer arithmetic, HashKey algorithms, sparse storage and the authored vector implementation separate. A record owning a buffer or forwarding a method is in scope independently of its eligibility as an element.
