# v0.3 compiler capability plan

Doc Status: planning

All four items are open proposals for v0.3. The starting point is the
[physical operations work](physical_operations.md) at `c83a68ee5` and its
[file audit](physical_audit_metadata.md). The v0.2 acceptance ledger stays closed.

The [PHS application language review](v03_application_language_review.md)
connects the capability work to application examples, v0.3 language decisions
and the v0.2 hotfix inventory.

The [PHS compiler investigation](phs_compiler_investigation.md) examines native
compiler storage, incremental builds, worker safety and self-hosting on Runtime 2
and LLVM 2.

## 1. User-defined types and collections

Start with a coverage matrix for the existing [Box and PairStore fixtures](../../compiler/tests/compiler_capabilities/libraries/records.inc).
Add an independently authored collection with a different storage layout and a
user-defined element with observable copy and destruction behavior. Use integer
elements for arithmetic tests. Compare source declarations and installed SDK imports.

| Operation | Evidence to check independently |
| --- | --- |
| Read by index | Key and value types, read binding, value copy or borrow |
| Replace an existing element | Writable receiver, replacement binding and value conversion |
| Compound update | Read, operator, conversion back to the element type and replacement |
| Append | Append permission and construction of the new element |
| Traverse | Traversal methods, iteration bounds, lifetime and invalidation rules |

Trace each result through role adoption, signature validation, preparation and
physical binding. Distinguish a missing semantic permission from an unavailable
backend implementation. Decide which capabilities can be derived from fields,
which require explicit adoption and which require a trusted provider. Review
whether existing roles need splitting, merging or removal before adding new ones.

Acceptance requires adding a second implementation of an established role without
branching on its name in general compiler code. Withdraw one role at a time and
check that unrelated operations still work. A method with a familiar name alone
must confer no permission.

## 2. Declarative operator and conversion strategies

Trace integer compound assignment and one checked narrowing cast from the
generated rules to [physical resolution](../../compiler/05_backend/lowering/physical_resolver.php).
Inventory remaining decisions about operand compatibility, promotions, result
types, conversion direction, write-back and descriptor requirements. Move
duplicated policy into the existing generated strategies. Keep evaluation order,
failure handling and target instruction selection in the compiler.

Test a reduced profile that removes addition write-back in one direction while
preserving ordinary addition, subtraction and reverse write-back. Compare
concrete and shared execution for mixed widths, overflow, checked conversion
and truncation. A failed conversion must leave the destination unchanged.

## 3. Diagnostics for missing capabilities

Have the same check that rejects an operation preserve the reason. Report the
operation, receiver or binder, required permission and first unmet prerequisite
at the relevant source span. Distinguish a readonly receiver, a missing role,
an invalid provider signature and a missing concrete implementation.

For example, when a readable list lacks replacement, the proposed diagnostic is
“Cannot apply `+=` to `Items<int>[int]`. Reading is supported, but writing the
result requires `IndexReplaceable<int,int>`.” Only suggest a role when it would
address the actual failure.

Check nested requirements, imported declarations and generic binders. Verify
that a corrected declaration clears the diagnostic on incremental rebuild and
that successful programs retain the same prepared facts and emitted behavior.

## 4. Simplify preparation and lowering

Start with indexed compound assignment in
[prepare.php](../../compiler/04_analyze/prepare/prepare.php). Compare it with
field updates, increment and conditional writes. Extract repeated decisions
where the operations have the same semantics. Keep admission and conversions
on existing prepared AST nodes. Lowering consumes those decisions and sequences
owner retention, key evaluation, acquisition, publication and cleanup.

Compare before and after traces for side-effecting keys, RHS replacement or
removal, both branches of `??=`, failed acquisition and reentrant destructors.
Identify the duplicate checks removed and explain any retained differences
between intrinsic storage and authored providers.

## Verification across all four items

Use the [generic](../metaprogramming_contract.md), [evaluation](../expression_evaluation.md)
and [buffer](../buffer_storage.md) contracts. Compare concrete and shared generic
bodies on C++ and LLVM 2 where supported. Record unsupported combinations and
specialization fallbacks explicitly. Verify that the shared cases actually emit
shared bodies. Compare clean builds with edits, rejection, restoration and no-op
rebuilds. Run focused checks locally and full matrices on dev002.
