# Plain inline structs

Doc Status: planning

Reviewed at `16f2acb55` for plain, copyable inline structs containing Basic
scalars or integer-backed enums. The field-derived PHS data initializer is
included where it constructs the same inline value. Owned fields, carriers,
collections, nested lifetime policies, restricted unions, and inheritance
have separate boundaries. [Struct contract](../../../compact_layout_types.md#structs) ·
[Typed data initialization](../../../data_initialization.md) · [Audit checklist](../audit_checklist.md)

## Explicit inline class values

The [record storage contract](../../../type_use_modifiers.md#record-storage-and-access)
extends the inline record path to eligible classes. The compiler retains
declaration rules for required fields and inheritance. Inferred construction
continues to select shared storage. An exact inline destination selects
in-place construction and the existing record cleanup path.

| Area | Grouped evidence |
|---|---|
| Formation and binding | Resolve `value<C>` in PHS, C++ and JS signatures. Reject invalid overrides, recursive layout, missing types, non-public destruction and constructors requiring an owner. |
| Operators and conversions | Independent scalar updates and string append. Reject conversions between the class handle and its inline value in both directions. |
| Calls | Copy and return through value parameters. Reject direct and transitive owner publication on an inline receiver. Check unique receivers before arguments, including moves and replacement through references. |
| Storage and lifetime | Inline fields, nullable presence, shared child identity, reverse destruction and throwing constructor rollback. |
| Control | Inline truth, early return, checked empty receiver and exception unwinding. |
| Incremental | Change a borrowed method to publish its receiver, change declaration kind and remove a referenced class. Compare failure, retry and recovery with a fresh project. |

The [fixture](../../../../compiler/tests/compiler_capabilities/inline_structs.phs)
and [incremental checks](../../../../compiler/tests/compiler_capabilities/inline_structs_incremental.php)
use the existing `compiler_capabilities_inline_structs` registration.
Inherited and polymorphic class layouts, collection publication of inline
classes and nested result shapes remain separate work.

On dev002 the expanded fixture passed both backends in 2.71 seconds in
isolation. All 19 capability fixtures passed. The full default suite passed
945/970 with the same 25 failing names as the starting revision. The optional
JSON selection retained its 20/21 result. The legacy `compiler_json_native`
test still declares result parameters.

Against `469fb5aed`, active compiler lines naming `record_kind::structure`
or `record_kind::class_type` fell from 70 to 64. Line-leading `if` and
`elseif` counts across changed compiler files increased by one. This includes
new admission and lifetime checks. The class byte layout remains word-sized
to preserve the existing incremental property ABI.

## Family coverage

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Nominal identity, field admission, and inline layout | Preparation resolves scalar field types through their generated declaration capabilities and checks enum defaults by nominal case. The same source field type carries through access and conversion. Plain integer and bool fields commonly use a private word, byte fields use compact storage, binary64 has its own representation, and enum fields use the enum's selected layout. |
| Operators | Field reads, writes, unary updates, and compounds | Field operands use the scalar's ordinary rules. Grouped cases cover int and narrow updates, checked compound write-back, bool mutation, and exact enum assignment. Preparation rejects bool increment and direct struct arithmetic. Existing integer field fixtures cover arithmetic, bitwise, and shift families across supported source flavors. |
| Casts and conversions | Field defaults, data arguments, assignment, and nominal boundaries | A structurally identical record cannot substitute for a different declared type. Keyed construction, plain assignment, and Basic scalar field defaults share operand lowering and use the conversion selected for their own context. |
| Calls | Named construction, cross-file value arguments and returns, and references | Field-derived keyed inputs reuse the call binder. Free functions take and return the inline aggregate by value. Passing a field of an ordinary inline local as a writable reference is rejected under the published stable-reference boundary. [Reference contract](../../../native_reference_safety.md#explicit-whole-field-borrows) |
| Storage, access, and lifetime | Default initialization, projection, value copy, and checked replacement | Declared and ordinary defaults supply values; required enum inputs need a case or keyed argument. Scalar-only copies use the lowered aggregate. Narrow writes preserve the slot on conversion failure. Failed keyed replacement preserves the previous record and skips remaining written inputs. Namespace and static storage, managed fields, and escaping field borrows are separate intersections. |
| Control structures | Field conditions, inline truthiness, enum selection, and failure | A field read keeps its scalar condition or enum selection rules. The inline value is always truthy and evaluating its operand preserves effects. The group observes a struct-valued call once, matches an enum field, and reads the old value in `finally` after two kinds of checked failure. [Inline-record condition contract](../../../conditional_expression_matrix.md#v02-inline-record-conditions--2026-10-07) |
| Declarations and binding | Field names, visibility, defaults, and incremental publication | A nominal record owns its fields and lookup. Preparation observes the enum type and default case, enforces field visibility, and republishes affected layout facts. Editing case range changes the compact enum field layout. Private access and a missing default case fail before replacing output, and recovery matches a fresh compilation. |

## Compiler-stage record

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|---|
| Layout and defaults | Generated type definitions supply scalar field admission and conversions. The record's own source supplies fields and visibility. | [Struct parsing](../../../../compiler/03_parse/structs.php) retains field types, visibility, defaults, and data construction mode. | The record owns a nominal symbol and its field index. Its layout watches referenced nominal types and default cases. | [Record preparation](../../../../compiler/types/struct.php#L393) checks field admission and enum default identity and settles the field conversion. | [Layout publication](../../../../compiler/05_backend/lowering/declarations.php#L632) uses integer representation facts and enum storage facts. [Default initialization](../../../../compiler/05_backend/lowering/records.php#L363) uses the prepared conversion for floating, byte, and optional integer fields. | The group checks ordinary and explicit defaults, binary64 rounding from an integer default, one-byte field storage, and two-byte compact enum storage. [Compact layout fixture](../../../../compiler/tests/compact_layout_native.py) and [enum field tests](../../../../compiler/tests/enum_fields.php) supply related frontend and layout evidence. |
| Construction, copying, and calls | Generated scalar conversions govern input admission. The record publishes its own named input signature and nominal identity. | A keyed literal retains inputs in written order. Function signatures and return expressions retain the authored record type. | Named fields bind through the generated data signature and ordinary source call symbols. | The [argument binder](../../../../compiler/04_analyze/prepare/prepare.php#L4514) settles inputs and conversions, including missing required fields. Ordinary calls check exact nominal type and reference eligibility. | [Field construction](../../../../compiler/05_backend/lowering/records.php#L210) stages inputs in evaluation order. [Record value lowering](../../../../compiler/05_backend/lowering/record_values.php#L118) uses direct calls and aggregate copies for unmanaged inline values. | The grouped C++ and LLVM fixture checks written order distinct from field order, cross-file passing and return, independent copies, and failed whole-value replacement. [Existing keyed initialization](../../../../compiler/tests/keyed_initialization.php) covers the separate authored-constructor and broader provider paths. |
| Field access and updates | Generated scalar types supply operator eligibility and conversion rules; source fields supply mutability and visibility. | Field reads, assignment, compound assignment, and update retain their receiver and field path. | The receiver resolves to a record whose field index supplies identity and access policy. | [Field write preparation](../../../../compiler/04_analyze/prepare/prepare.php#L303) checks access and selects assignment or compound conversion and operator facts. | [Field assignment](../../../../compiler/05_backend/lowering/owners.php#L82) selects a projection and a scalar write route. Numeric compounds reuse prepared operation and write-back. | [C++](../../../../compiler/05_backend/emit_cpp/function.php#L511) and [LLVM](../../../../compiler/05_backend/emit_llvm/function.php#L507) emit projections and shared operations. The group executes field mutation and overflow recovery, and checks preparation diagnostics. |
| Condition, selection, and transfer | Truthiness belongs to the inline record; a projected field uses its own generated type capabilities. | Reads and calls remain ordinary condition or match subjects, with explicit return and finally constructs. | The condition body uses the ordinary lexical scopes, and field lookup observes the nominal layout. | Preparation admits an inline record condition and independently checks the enum field's match against its nominal cases. | [Selection lowering](../../../../compiler/05_backend/lowering/selection.php#L42) evaluates the condition operand and follows the selected branch. A checked field or construction failure leaves the previous destination visible to cleanup. | The native group checks one effect in a struct-returning condition, enum-field selection, by-value returns, and two failure paths. |
| Incremental recovery | Built-in metadata remains fixed throughout edits. | An enum-only edit retains both the struct declaration AST and the caller AST. | Enum case changes and struct access changes publish through the watched declarations. | Layout, field access, and dependent body facts are rechecked. | Successful changes produce a new layout. Errors preserve the previous bundle. | The [resident fixture](../../../../compiler/tests/compiler_capabilities/inline_structs_incremental.php) checks compact width changes, private-field and missing-case errors, repeated failure, no-op reuse, and fresh-equivalent PHS recovery. |

## Findings and follow-ups

| Finding | Disposition |
|---|---|
| `struct Gauge { public float $scale = 2; } $gauge Gauge;` prepared a `numeric_floating` conversion that default-field lowering rejected. | Complete. A destination with `f64` storage uses the prepared conversion through the ordinary scalar operand path. The grouped native test checks literal identity, integer conversion, and binary64 rounding in PHP, C++, and JS on both backends. [Default lowering](../../../../compiler/05_backend/lowering/records.php#L363) |
| Scalar defaults, explicit data inputs, and ordinary field assignments selected overlapping scalar storage and conversion routes. | Complete for the Basic scalar path. The three callers use the normalized scalar storage query and one field operand helper. Caller dispatch fell from nine scalar arms to three, with a single shared byte specialization. The scalar store or publication stays in its original caller. |
| Optional-width integer fields such as `uint16` currently use private signed-word storage, while byte and integer-backed enum fields can be physically narrow. | Recorded representation boundary. Range and write-back remain governed by the source type. Any storage change needs explicit layout and ABI review because layout queries expose the physical size. |
| The field inventory found a parser rejection for `**=` and no value-producing numeric field forms. | Complete for the reviewed instance-field cases. Admitted `**=` uses ordinary compound preparation. Parenthesized numeric field compounds yield the new value. Bare numeric field prefix and postfix updates yield independent snapshots as complete local RHS values. [Field inventory](../inline_struct_field_inventory.md#numeric-operator-and-result-inventory) |

[Field inventory](../inline_struct_field_inventory.md)
· [Grouped fixture](../../../../compiler/tests/compiler_capabilities/inline_structs.phs)
· [Cross-family ledger](../cross_family_ledger.md#plain-inline-structs)

## Verification

Seven focused checks passed locally, including the native record, enum-field,
and integer field update regressions. The grouped inline struct test passed in
1.79 seconds in isolation with C++ execution, LLVM execution and IR verification,
and PHS incremental recovery. The existing keyed initialization suite separately
failed because it expects `echo [1 => 2];` to be rejected in PHS. A focused
rerun of that preparation case reproduced the acceptance. The full suite
remains unverified because dev002 did not resolve.

Eight focused checks passed for the floating-default correction. The grouped
test took 2.15 seconds in isolation. It also checks resident recompilation
after editing the integer default, preparation failure for a string default,
and fresh-equivalent recovery in all three source flavors.

The shared field operand refactor produced byte-identical lowered IR, C++ and
LLVM from the original grouped fixture. Its expanded fixture verifies prepared
float-to-integer and integer-to-bool defaults in all three source flavors,
converted keyed inputs, and destination preservation on failed plain writes.
