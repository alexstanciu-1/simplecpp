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

## Null and carrier presence

**Verified for the plain null and nullable bool boundary.** A null literal may
construct an absent optional, and a present false value must survive coalescing.
`compiler_capabilities_null_presence` exercises both routes and counts the
fallback calls on C++ and LLVM. The carrier and dynamic family pass owns the
remaining wrapping, extraction, sentinel and stored-error states. [Fixture](../../../compiler/tests/compiler_capabilities/null_presence.phs)

## Void and nonreturning control flow

**Verified for the plain void and direct PHP never call contracts.** A void
call can complete normally, including when forwarded through a return and
finally. A never call cuts off normal continuation but may throw through
catch and finally. `compiler_capabilities_void_never` checks the different
control flow and the shared native void result shape on C++ and LLVM.
`compiler_never_native` covers direct methods and resident recovery after
signature and body edits. Callback, async, generator, and virtual return
contracts remain with the callable and runtime family pass.
[Grouped fixture](../../../compiler/tests/compiler_capabilities/void_never.phs) ·
[Recovery fixture](../../../compiler/tests/never_native.py)

## Integer-backed enum representation

**Verified for plain enums, namespace globals and the inline field intersection.** Nominal source
identity, the integer type exposed by `enum_value`, and the selected private
storage width are separate facts. The grouped test covers signed compact
storage, an explicit fixed-width backing, typed field layout and copying,
exact reference binding, and membership checks on the full integer word.
Qualified cases initialize typed or inferred namespace globals in C++, PHP and JS.
Records and classes own static fields, broader field lifetime and construction;
carriers own presence and payload rules; collection passes own the supported
enum element/key recipes. String-backed and payload enums have their own
identity and selection rules. [Enum matrix](matrices/integer_backed_enum.md) ·
[Grouped fixture](../../../compiler/tests/compiler_capabilities/integer_enums.phs)

## Scalar payload enums

**Audited for PHS variants carrying Basic scalars.** The grouped fixture
exercises case construction, value copying, call boundaries, and positional
match bindings. Strings own text and byte semantics, records and classes
own retained object lifetime, and the collection and carrier passes own their
payload-enum storage intersections. String-backed enums follow the Strings
audit. [Family matrix](matrices/scalar_payload_enum.md)

## Plain inline structs

**Audited for Basic scalar and integer-backed enum fields.** The grouped
fixture covers defaults, keyed construction, independent value copies, field
updates, direct by-value calls, and checked failure before a destination changes.
The resident fixture covers enum layout edits and field access and default
invalidation. Strings and other managed fields, required owners, collection
storage and optional records remain with their family audits. [Family matrix](matrices/inline_struct.md)

## Owned string ownership and text operations

The [owned string matrix](matrices/owned_string.md) covers byte identity,
output and formatting, and the lifetime of copies and ordinary call results.
Shared string lowering now preserves the destination's original value
across an [aliased compound RHS](matrices/owned_string.md#compound-assignment-with-an-aliased-rhs).

| Follow-up owner | Intersection to carry forward |
| --- | --- |
| Namespace globals | Literal-initialized owned strings share static construction and destruction with record properties. Cross-file reads, copying and incremental recovery have grouped C++ and LLVM evidence. |
| Records and enums | Reuse the string transfer rules for managed field initialization, replacement and cleanup. String-backed enums own membership and nominal equality. String payload enums own variant construction and extraction. |
| Positional and keyed collections | Reuse string byte equality and copy behavior. Collections own slot replacement, key admission, presence and traversal. |
| Carriers and dynamic values | Reuse the string conversion and formatter once payload or stored kind is selected. Carriers own absence, errors, payload borrowing and extraction. |
| Calls and runtime types | Reuse owned value and borrowed text routes. Callable and runtime audits own capture, async/generator transport, and values retained across suspension. |

## Carriers at direct calls and by-value returns

The lowered signature identifies owned argument slots and their storage.
Shared, weak and unique arguments use one staging path in written argument order.
A prepared required-owner conversion checks the staged slot before evaluating the
next argument. The grouped fixture verifies shared retention across a rebind,
weak expiration, a moved unique owner's destruction before caller cleanup,
and by-value snapshots of a nullable integer and a Result on C++ and LLVM.
[Grouped fixture](../../../compiler/tests/compiler_capabilities/carrier_value_arguments.phs)

By-value owner returns use the same staging and presence check. Through a
finalizer, the grouped fixture checks shared retention across a rebind,
weak expiration, delivery of a moved unique value, and exactly-once cleanup
when the finalizer throws. It also checks that nullable absence and a Result's
original error survive finalization. [Return lowering](../../../compiler/05_backend/lowering/returns.php#L114)

## Carriers in local owner storage

Local initialization uses the same checked owner snapshot. The common assignment
path for locals and writable reference parameters stages a checked conversion
before replacing the slot. The grouped fixture checks that a failed conversion
preserves the original local or caller value, that unique assignment empties the
source, and that weak writes release temporary strong sources at full-expression
exit. [Owner storage lowering](../../../compiler/05_backend/lowering/owners.php#L289)

Plain shared and weak instance-field assignments stage the incoming handle with
the prepared conversion before committing the store. A synchronous rebinding
RHS can change the ordinary destination. A shared receiver selected before a
suspending RHS stays live through the store. The grouped fixture checks both
orders, failed shared write-back, and weak expiration through inline, shared,
and unique receivers. [Grouped field fixture](../../../compiler/tests/compiler_capabilities/managed_field_writes.phs)

## Keyed storage of inline records with authored cleanup

**Implementation gap. Owner: keyed collection pass.** An inline record can
contain both direct native fields and child records with authored destructors.
Direct inline storage and shared or unique allocation use their ordered cleanup
plans. Storing that inline record as a hash value still fails in shared lowering.
The keyed collection pass should trace the stored value's copy, replacement,
and removal through the record-table callback on C++ and LLVM. The direct
`hash<shared<T>,K>` and `hash<weak<T>,K>` handle-slot tests already in the owner
matrix cover their own storage contract.
[Direct owner construction evidence](matrices/owner_handles.md) ·
[Record-table lowering](../../../compiler/05_backend/lowering/hashes.php#L439)
