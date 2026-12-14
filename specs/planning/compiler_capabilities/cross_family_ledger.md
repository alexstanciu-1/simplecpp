# Cross-family audit ledger

Doc Status: planning

[Family matrices](matrices/README.md) · [Program progress](progress.md)

Use one entry for an interaction with a shared contract and review owner.
Record the participating families, the exact scope, evidence or open questions,
and which pass will review it. Record the permanent fixture and registered test
once per interaction. Link here from the participating family matrices.

## Integer and floating-point

**Audited for the active plain numeric families.** Mixed eager arithmetic
selects floating execution in either operand order. Integer-to-float rounds;
float-to-integer truncates and checks the range at its admitted typed and
explicit boundaries. Ordinary assignment and compound write-back have their
own permissions. Python division keeps its published operation and bounded
operand domains. Carrier and boxed behavior remain with their family passes.
The grouped fixture covers both operand orders, runtime rounding beyond 2^53,
checked conversion failure, and integer RHS compound promotion on both backends.
[Numeric operator audit](numeric_operators_audit.md) ·
[`compiler_capabilities_floating_boolean` fixture](../../../compiler/tests/compiler_capabilities/floating_boolean.phs)

## Boolean and numeric scalars

**Audited for plain scalars.** Typed destinations and casts use the generated
conversion rows. Truth testing follows the separate condition rules, including
Python's bool-only logical operands. Boolean arithmetic rejects during
preparation. The grouped fixture executes signed-zero and nonzero truth
conversion, boolean-to-integer conversion, boolean return and call boundaries,
and lazy branches on both backends. Integer-family conversion boundaries retain
their existing tests. Carriers and dynamic kind checks remain separate.
[Family conversions](../../../compiler/tests/family_conversions.php) ·
[Logical cases](../../../compiler/tests/logical.php) ·
[Grouped fixture](../../../compiler/tests/compiler_capabilities/floating_boolean.phs)

## Narrow indexed numeric updates

**Verified locally for the committed slice `084973b55`.** Integer scalars,
positional collections, and keyed collections share this entry. Published
mutable vectors and hashes use width-preserving increment and decrement and
the scalar rule for admitted numeric compounds. The focused fixture checks
unsigned wrap, checked write-back, missing entries, and removal during the
RHS on both C++ and LLVM. The recovery fixtures cover C++, PHP, and JS source
flavors. The positional and keyed collection passes can reuse this evidence
when reviewing their other access and lifetime rules.

The registered tests are `compiler_lowered_ir_narrow_vector_fields` and
`compiler_indexed_compounds`.
[Contract](../../array_semantics.md#indexed-compound-updates) ·
[Native fixture](../../../compiler/tests/fixtures/lowered_ir/narrow_vector_fields/main.phs) ·
[Recovery fixtures](../../../compiler/tests/indexed_compounds.php)

## Floating-point vector indexed updates

**Implementation gap. Owner: positional collection pass.** A published
`vector<float>` admits the scalar update and compound in preparation, then
shared lowering rejects the indexed statement. Reproduced with PHP-flavor
`$v vector<float> = [2.5]; $v[0]++;` and, separately, `$v[0] += 1.0;`.
Both fail during shared lowering with an unsupported indexed AST statement.
The current floating compound contract has a local/parameter slice and places
indexed destinations outside that slice. Decide whether to reject this route
in preparation or extend the indexed mutation contract. Retain the chosen
behavior as a grouped capability regression in the correction slice.
[Float compound contract](../../compiler_scalars_v0_2.md#float64-compound-statements--2026-11-05) ·
[Indexed preparation](../../../compiler/04_analyze/prepare/prepare.php#L328) ·
[Shared indexed lowering](../../../compiler/05_backend/lowering/collections.php#L571)

## Basic scalar boundaries for later families

| Review owner | Interaction to carry forward |
|---|---|
| Strings and allocation-backed values | Numeric parsing and formatting, scalar output capability, and the difference between text conversion and ordinary assignment. |
| Records and enums | Numeric enum backing and compact layout, scalar field and constant contracts, and nominal identity versus a shared underlying representation. |
| Positional and keyed collections | Available scalar elements and keys, bounds, key identity, traversal and typed mutation. Reuse the indexed tests above where they apply. |
| Carriers and dynamic values | Present false and zero, boxing and extraction, conversion of saved numeric payloads, and failure or sentinel states. |
| Callable and runtime types | Exact scalar bindings for callbacks, generators, async and joined workers, including transport ABI and values live across execution boundaries. |
