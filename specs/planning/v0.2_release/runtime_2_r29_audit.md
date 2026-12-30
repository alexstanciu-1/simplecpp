# R2-9 · Recursive physical descriptor composition

Doc Status: planning

Baseline [R2-8](runtime_2_r28_results.md) at `97487c63c`. Audit only. Keep the opt-in source provider, existing permissions, 16-byte compact owner, tagged failure protocol and LLVM-only implementation. No production switch.

## Focused evidence

Local PHS builds at -O1 used the isolated R2-8 staging tree with the collections source selected. Failed builds provide evidence of the first observed blocker only. No timing claims.

| Probe | Observation |
|---|---|
| Copy an ordinary record with a string field | Printed abc. The lifetime exists for an ordinary value. |
| Generic identity over an integer record, string record, shared class or vector of integers | Missing physical projection for element_r_… or element_shared. |
| vector of integer records, string records or class handles | Missing buffer-element service for the record or shared slot. |
| Nested int and string vectors, three vector levels, nested typed literal, nested indexed write | Missing buffer-element service for an applied record. Reaching that check does not establish that the generated paths work. |
| Inline record containing a vector field | Missing LLVM 2 field storage for the nested record. This fails independently of a containing vector. |
| Four-word record in vector and generic identity | Reached the same requirement or projection errors as small records. These do not prove scratch safety. |
| first<T>(const vector<T> &$v):T and push<T>(vector<T> &$v,T $x):void, with int | Printed 4 and 5. Each emitted a shared fn_g body. |
| wrap<T>(T $x):vector<T> using a local vector, append and return, with int | Printed 4 with a concrete function body. Track this independently of element storage. |

## Existing machinery and gaps

1. [Element_Provider](../../../compiler/04_analyze/prepare/element_provider.php) already separates range lifetime, fixed temporary storage and abstract products. Keep semantic Element independent from the selected target's physical coverage. Reject unsupported physical paths before emitting any partial unit. Do not introduce a catalog key for each record.
2. [Lowered layouts](../../../compiler/05_backend/lowering/declarations.php) already describe field indices, buffer children, guards, extents and active cases. require_range records children before descending. [Publication](../../../compiler/05_backend/lowering/publication.php) distinguishes composable data from legacy record provider bodies. Preserve this distinction and collect transitive layout dependencies in every consuming unit. Avoid traversing an owner's pointee as an inline field.
3. [Runtime requirements](../../../compiler/05_backend/lowering/requirements.php) and [collection lowering](../../../compiler/05_backend/lowering/element_collections.php) request literal buffer-element slots. [LLVM 2 descriptors](../../../compiler/05_backend/emit_llvm_2/descriptors.php) repeat the target check. Qualify composites from their children and retain the target catalog for physical leaves. Preserve strong handle lifetime independently of the payload's copyability.
4. [LLVM 2 record types](../../../compiler/05_backend/emit_llvm_2/ownership.php) need nested inline storage. [Lowered element layout](../../../compiler/05_backend/lowering/elements.php) assigns an aggregate a nominal 24-byte scratch bound. Never use that as an actual array stride. Mine [the previous LLVM emitter](../../../compiler/05_backend/emit_llvm/sequences.php) for target GEP offsets, extent and field order. Leave its external scpp_record_* calls and native range ABI behind.
5. The private physical descriptor currently has stride, alignment, three operation pointers and a trivial flag. Its callbacks receive no descriptor context. A common copy routine cannot discover which nested children to acquire from two untyped addresses. Prefer passing the descriptor itself to its operations and adding immutable child metadata only for composed types. Keep direct leaf paths where available. Update every indirect caller including [managed transfers](../../../compiler/05_backend/emit_llvm_2/managed.php), [dense operations](../../../compiler/05_backend/emit_llvm_2/buffers.php) and [mutation](../../../compiler/05_backend/emit_llvm_2/mutation.php) together. Invalidate affected artifacts. No descriptor on individual values and no open generic archive ABI.
6. Dense growth and erase currently relocate bytes. Only admit values proven safe for that exact operation. Keep fresh acquisition, failure rollback, release and replacement distinct. Stage before commit, unwind only completed children in reverse order and preserve real final strong release. A boolean failure result can represent allocation failure. Do not silently map other failure kinds to allocation failure. Defer authored destructors, polymorphic owners, discriminated and guarded fields until their additional rules are covered.
7. [Shared binding](../../../compiler/04_analyze/prepare/generics.php) has separate vector output restrictions, and [the call graph](../../../compiler/04_analyze/prepare/shared_generics.php) restricts forwarding such outputs. These are inspection points. The wrap probe alone does not establish which condition selected its fallback.

## Proposed four stages

1. Resolve reachable physical layouts from existing facts, separate concrete size from scratch limits, cover exact scalar records and arrays of compact owners. Check target sizes, padding, alignment, repeated children, missing leaves, recursion termination and deterministic incremental invalidation. **Checkpoint 1** verifies geometry, rejection and unchanged scalar and string paths.
2. Thread child context through private physical operations. Share compact owner and plain record lifetime algorithms. Cover vector<vector<int>>, vector<vector<string>>, three levels and records with string or vector fields. Require independent copies, self-append, aliasing replacement, grow, resize, erase, clear and injected failure at each acquisition. **Checkpoint 2** verifies cleanup and shared implementation counts as nesting grows.
3. Add exact shared class elements using existing retain and final-release operations. Check independent container storage with shared payload identity. Exercise reads, checked writes, traversal, generic identity, first and push across the eligible matrix. Verify writable nested access preserves the selected root across RHS effects. Keep unsupported shapes explicit.
4. Run integrated dev002 verification with sanitizers, allocation failures, source and field edits, clean equivalence, object dependencies and R2-8 benchmarks. Count descriptors, operation bodies, visible copies, adapters and concrete fallbacks separately. A new constant per distinct physical composition is expected. A new vector algorithm per composition is not.

Recommend retaining the existing 24-byte, alignment-8 limit only where fixed scratch is required. Test wider address-only operations separately and reject unsafe transfers. Keep generic factories returning a new collection, arbitrary-size generic temporaries, hash publication and new source permissions as separate decisions. Prefer a single shared descriptor context over generated per-record callback wrappers.
