# Inline struct field inventory

Doc Status: planning

Reviewed at `1c5df5b61`. This inventory checks the field surface of plain inline
structs with Basic scalars and integer-backed enums. It also locates the adjacent
field paths for later family audits. [Family matrix](matrices/inline_struct.md) ·
[Struct contract](../../compact_layout_types.md#structs) · [Stage checklist](audit_checklist.md)

## Field operations in the current slice

| Operation | Admission and prepared facts | Lowering and evidence |
|---|---|---|
| Declare a field | The parser retains the written type, initializer and access modifiers. The nominal struct owns the field index and duplicate check. Type resolution handles aliases and module availability. Built-in field eligibility comes from the generated declaration capability. | Layout publication consumes the resolved type. Byte uses compact storage in plain structs, bool and most integer fields use a normalized word, binary64 has floating storage, and integer-backed enums use the enum's selected layout. Layout queries observe the resulting native field. [Parsing](../../../compiler/03_parse/structs.php) · [Admission](../../../compiler/types/struct.php#L335) · [Layout](../../../compiler/05_backend/lowering/declarations.php#L630) |
| Initialize from a field default | Preparation resolves literals and visible constants and settles the field conversion. A plain enum field needs an admissible case, an explicit data input, or initialization under the constructor rules. | The shared scalar operand helper consumes the conversion before storing. Enum fields retain nominal identity and the enum tag. The grouped fixture checks ordinary defaults, converted defaults, and floating rounding. [Default preparation](../../../compiler/types/struct.php#L407) · [Default lowering](../../../compiler/05_backend/lowering/records.php#L363) |
| Initialize from an explicit input | PHS field-derived keyed construction binds literal keys to constructor inputs and checks missing and duplicate inputs. Authored constructors use ordinary signatures and field-initialization rules. | The keyed caller evaluates and converts explicit values in written order before constructing in field order. PHP, C++ and JS field defaults and the grouped PHS keyed case already use the same scalar operand helper. [Data contract](../../data_initialization.md#named-construction-of-data-records) · [Input lowering](../../../compiler/05_backend/lowering/records.php#L161) |
| Resolve and read | A field read checks receiver type, nominal field identity, visibility, and constructor read readiness. A read keeps the declared scalar or enum type. | Both emitters consume the same field projection and typed load. The grouped fixture uses bool conditions, float and integer comparisons, and an enum-field match. [Field resolution](../../../compiler/04_analyze/prepare/prepare.php#L2289) |
| Assign with `=` | Preparation checks a writable receiver and field, then selects the conversion for the assignment context. Defaults and typed inputs can have a different conversion policy. | The scalar operand helper evaluates the RHS and applies the prepared conversion. The assignment caller selects or retains the destination according to its receiver form and commits on success. A failed checked byte conversion preserves the old value. [Write preparation](../../../compiler/04_analyze/prepare/prepare.php#L303) · [Assignment](../../../compiler/05_backend/lowering/owners.php#L165) |
| Compound numeric write | The destination type admits the operator and settles left conversion, RHS conversion, execution type, and checked write-back. Readonly and visibility checks still apply. | Stable field selection encloses the same scalar compound kernel used by locals. The kernel snapshots the old value before an effectful RHS, and stores after computation and write-back. [Field dispatch](../../../compiler/05_backend/lowering/control.php#L127) · [Compound kernel](../../../compiler/05_backend/lowering/numeric.php#L235) |
| Increment and decrement | The generated update capability admits both operators. The property AST retains prefix or postfix spelling. | Fields and locals use the same `numeric_update()` operation. The field statement stores the result into the selected place. The grouped and supplemental checks cover the discarded-value forms. [Update admission](../../../compiler/04_analyze/prepare/prepare.php#L1678) · [Update kernel](../../../compiler/05_backend/lowering/numeric.php#L321) |
| Enforce private or readonly access | Private reads and writes resolve against the declaring type. PHS `private(set)` grants public reads and owner-only writes. Readonly initialization and later reassignment use the constructor/access checks. | Access errors are settled in preparation, including compound and update forms. The resident struct fixture checks a visibility edit. The PHS probe also rejected a private-set compound and a readonly increment. [Visibility contract](../../instance_methods_v0_2.md#php-bootstrap-compiler-coverage) · [Write guard](../../../compiler/04_analyze/prepare/prepare.php#L1610) |
| Copy, pass, return, or borrow | Aggregate copies and by-value calls require the declared nominal type. Whole-field borrows require a receiver with one of the published stable origins. | Plain inline aggregates copy their scalar fields independently. A field of an ordinary inline local fails the direct writable-reference probe. Current-receiver and selected shared-owner borrows have their own rules. [Grouped inline test](../../../compiler/tests/compiler_capabilities/inline_structs.phs) · [Borrow contract](../../native_reference_safety.md#explicit-whole-field-borrows) |
| Publish edits and recover | Record layout observes field types and enum cases. Dependent bodies watch the nominal declarations and access rules. | An enum-only edit changes a compact field's layout without reparsing the struct or its caller. Visibility, default and missing-case errors preserve prior output. Resident recovery matches fresh emission. [Incremental fixture](../../../compiler/tests/compiler_capabilities/inline_structs_incremental.php) |

## Numeric operator and result inventory

| Destination or use | Observed coverage and boundary |
|---|---|
| Active signed and unsigned integers | Statement `+=`, `-=`, `*=`, `/=`, `%=`, `&=`, `\|=`, `^=`, `<<=`, and `>>=` share the prepared arithmetic, bitwise, or shift path. Checked narrowing precedes write-back. The supplemental native probe covers `int`, `byte`, and `uint16`; the existing optional integer fixtures cover the other active widths. Transport-only `uint64` remains outside arithmetic. |
| Binary64 fields | Statement `+=`, `-=`, `*=`, and `/=` work with float operands and admitted canonical integer RHS operands. Preparation rejected float `%=` and int destination with a float RHS in the PHS probes. [Directional compound contract](../../expression_evaluation.md#float-destination-mixed-compounds--2026-10-19) |
| Prefix and postfix | Both `++` and `--` work as discarded field updates with either spelling on the tested numeric types. A PHS final `for` clause accepted and emitted both spellings. Bool and integer-backed enum fields reject numeric updates. |
| Other compound spellings | The property parser now forwards `**=` to the same operator admission used for locals. An `int` field admits it; the grouped preparation probe rejects it for a `byte` field. Plain scalar `??=` requires the nullable-carrier capability. Text and boxed-key operators have separate routes. [Property parser](../../../compiler/03_parse/parser.php#L1821) |
| Consumed result | Parenthesized numeric instance-field compounds yield the new value. Bare prefix and postfix numeric field updates are accepted as complete plain local RHS values and yield the new and old value respectively. The grouped fixture verifies both forms in PHP, C++, and JS source on both backends. [Instance field contract](../../instance_methods_v0_2.md#php-bootstrap-compiler-coverage) |

## Adjacent field paths

| Path | Existing rule and audit owner |
|---|---|
| Nested inline records and instance methods | Projection walks the declared field chain. Nested construction and copy follow the embedded value; methods can write the current receiver under normal access rules. Inheritance, authored destructors, and managed nested lifetimes belong to the record and class passes. |
| Shared and other handle-backed fields or receivers | Preparation checks presence and writability. Effectful updates retain the selected shared root so replacing the variable does not redirect the write. The existing native lifetime fixture covers RHS mutation, replacement, cleanup, and a failed checked write-back. Broader ownership belongs to the record and class passes. [Selected owner rules](../../expression_evaluation.md#php-scalar-field-stores-through-selected-shared-owners) · [Lifetime fixture](../../../compiler/tests/optional_integers.php#L271) |
| Static fields and namespace storage | Type-owned fields resolve through named storage, and expression qualification can carry effects. Numeric static updates reuse the same arithmetic kernel. Namespace globals have separate admission and initialization rules. Review additional storage families alongside static or global publication. [Static storage](../../static_members_v0_2.md#type-owned-properties) · [Globals](../../namespaces_v0_2.md#explicit-globals) |
| String, carrier, and collection fields | Text concat and copying, presence and coalescing, and indexed or keyed mutation each have a separate contract and lowering path. Their field interactions belong to the Strings, carrier, or collection audits. [Cross-family ledger](cross_family_ledger.md) |
| Restricted unions, runtime fields, and boxed members | Active-member checks, runtime field contracts, and computed key paths each use their own admission and access. These remain distinct from a declared field of a plain inline struct. [Restricted union contract](../../compact_layout_types.md#restricted-unions) |

## Review disposition

The numeric path has one prepared operation contract and one general compound
kernel. The direct local fast path covers identity-conversion integer-word
`+=`, `-=`, `*=`, `|=`, and `^=`. It is an optional optimization for fields
after a suitable destination is selected. Division, remainder, shifts, and
checked narrowing remain on their established paths. The syntax corrections
use the general kernel for newly admitted numeric field results.

The supplemental two-backend test ran the ten integer compounds and both
spellings of both updates on `int`, `byte`, and `uint16`. It also ran the four
floating compounds with integer and float RHS values and all four floating
update forms. It built the PHP, C++, and JS fixtures into one program per
backend. Both executables returned success with `0:0:0`; LLVM verification
passed. Each case reset the field to 12 first and checked the result directly.

Ten focused CTest checks passed, covering inline structs, enum fields,
optional integer preparation and native execution, static narrowing and
instance update lifetime, floating updates, lowered records, and readonly
nested field access. The full suite remains unverified because dev002 did
not resolve.

The follow-up also verified that a result-producing compound kept the original
shared owner through an RHS that mutated and replaced it. C++ and LLVM both
produced the same result snapshot and stored it on the original instance.
Fourteen focused checks passed for the follow-up, and the original statement
inventory produced byte-identical C++ and LLVM output after the change.
