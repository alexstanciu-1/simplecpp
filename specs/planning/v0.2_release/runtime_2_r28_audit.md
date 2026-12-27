# R2-8 proposal · Standard vector binding and ordinary operations

Doc Status: planning

Baseline [R2-7](runtime_2_r27_results.md), staged Runtime 2 compiler with the collections source package enabled. The goal is to use the same authored declaration and shared implementations through ordinary language syntax. Keep the package opt-in and the existing production default.

## Focused local observations

One PHS application per probe, LLVM 2 at -O1. These observations describe the unmodified R2-7 build. Tests below use RuntimeVector<int> unless indicated. The standard spelling vector<int> failed type resolution even for an empty local.

| Operation | Observation |
|---|---|
| Append with brackets, read, replace, self-append, count | Successful. Replacing a copied local left the original unchanged, printing 49 for original 4 and copy 9. |
| Value foreach | Key and value printed 04. A string element printed first. |
| Return an owned vector, mutate through a writable reference parameter | Separate programs printed 4 and 5 respectively. |
| Typed list literal [4,5] | Routed to named data construction. |
| Indexed isset, +=, standalone ++ and writable foreach | Rejected during preparation. Test separately after standard binding. |
| Read index zero through a const reference parameter | Reported a write through a read-only reference. Verify the standard checked projection before changing any method permissions. |
| Pass a local by value to a function reading at(0) | Reached LLVM signature emission and failed with missing transport snapshot. |
| Append an inner vector and read it back | Physical buffer element qualification rejected the inner record. |

## Reuse and boundaries

[Source attachment](../../../compiler/01_prepare_inputs/modules.php) already tracks the trusted unit. [Availability](../../../compiler/types/availability.php) describes family selection, method visibility, projections and access. [Type resolution](../../../compiler/types/resolution.php) already shares canonical applications between explicit and inferred types, but installed_collection requires installed plans. [Record declarations](../../../compiler/03_parse/structures/structs.php) currently assign the standard family during installation. Separate validated family identity from implementation delivery. A source declaration must still prepare its own bodies. Never synthesize installed plans or grant access by matching a name, field shape or List implementation.

Reuse [preparation](../../../compiler/04_analyze/prepare/prepare.php) for typed literals and traversal and [collection lowering](../../../compiler/05_backend/lowering/collections.php) for checked slots, presence and snapshot before update. Audit dependencies on installed roles and diagnostic strings before routing these paths to LLVM 2. [Buffer emission](../../../compiler/05_backend/emit_llvm_2/buffers.php) already has selected addresses, counts and checked operations. Verify each emitted guard and failure cleanup. Keep the [ordinary traversal rules](../../collection_traversal.md), [index rules](../../index_operator.md) and [vector contract](../../vector_slice.md).

[Signature emission](../../../compiler/05_backend/emit_llvm_2/renderer.php) accepts buffer and string snapshots but lacks a general owned record snapshot. A pointer alone cannot establish value semantics. Reuse prepared transfer, existing record copy and cleanup, including partial failure and caller/callee ownership. Keep [element qualification](../../../compiler/05_backend/emit_llvm_2/descriptors.php) separate. Passing a vector by value and storing one as an element exercise different protocols.

## Proposed stages

1. Bind the trusted source declaration through the existing standard family selection. Validate the method and private storage contracts, watch the declaration and include selection in incremental invalidation. Retain RuntimeVector as a compatibility spelling in the opt-in package with one identity. Test missing package, spoofed declaration, edits and recovery.
2. Exercise typed empty and populated literals, contextual inference where already permitted, count, indexed presence, reads, append and replacement. Check single evaluation, self-aliasing, bounds failures and partial initialization. **Checkpoint 1** verifies canonical identity, shared body counts and absence of native collection linkage.
3. Complete value arguments, owned returns, const and writable reference access, admitted compound and update families, value and writable traversal. Test effects that grow or shrink the owner, early exits and failure cleanup with heap strings. Preserve existing restrictions on structural mutation and escaping references. **Checkpoint 2** verifies independent copies, reference identity, cleanup and rejection cases.
4. Replay the five R2-7 element families on applicable operations. Compare clean and incremental builds, sanitizer runs, shared definitions, visible copies, descriptors, concrete fallbacks and dependencies on dev002. Report a nested-vector and managed-record eligibility matrix with explicit diagnostics. Keep quick checks local until final verification.

Recommend a separate R2-9 for recursive physical descriptors and managed record element qualification. Do not promise nested storage in R2-8 or silently fall back to a native implementation. Defer hash, broader installed SDK features and optimization. Preserve the R2-7 performance baseline for comparison.
