# Payload enums with Basic scalar payloads

Doc Status: planning

Reviewed at `08e7bcdbe`. The PHS contract admits `int` (canonical `int64`), `bool`,
`float` (canonical `float64`), `byte`/`uint8`, and `uint16` with the numeric
module. Cases without payloads belong to the same enum. The reviewed scope
covers these variants and ordinary scalar operations on extracted values.
[Payload enum contract](../../../compact_layout_types.md#enum-cases-with-payloads) ·
[Match contract](../../../match_v0_2.md) · [Audit checklist](../audit_checklist.md)

## Family coverage

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Nominal enum, ordered payload types, internal representation | Variant names and payload positions are authored. Layout has a private tag plus fields shared by position and storage kind across variants. Signed words hold integer and bool values, and binary64 uses the floating transport. Borrowed and allocation-backed payload policies belong to later passes. |
| Operators | Enum as a whole and scalar values inside an arm | The payload enum exposes variant selection through `match`. The source contract publishes no backing arithmetic, ordering or bitwise operations for the enum. The bound locals resume ordinary scalar operators with their declared types. The grouped fixture checks boolean logic, arithmetic, float and narrow comparisons in selected results. Preparation rejects direct addition, an explicit integer cast, and the backed-enum `enum_value` helper. |
| Casts and conversions | Constructor conversion and nominal copy | Preparation uses ordinary value-argument conversions per payload position and the existing nominal value rules around enum calls and assignment. Pattern bindings use the declared types directly. The checked byte regression checks failure before replacement and before a later payload argument runs. |
| Calls | Case construction, cross-file argument and result | Qualified case calls take positional inputs. Nullary cases use the case name. Authored enum methods are outside this source contract. A provider and caller exchange the inline value, and a provider returns a match whose arms construct the same enum. |
| Storage, access, and lifetime | Local initialization, copy and replace | The scalar-only representation uses ordinary aggregate storage without a managed payload. Replacing the source preserves a prior copy. A match takes one subject snapshot. Namespace globals, static fields, embedded records, and collection or carrier storage remain separately owned intersections. |
| Control structures | Match selection, bindings, exhaustiveness, and failure | A qualified case label selects by tag; a positional pattern introduces exact scalar locals in its own result. Bare and grouped labels can discard payloads. Preparation checks case identity, duplicate labels, naming and arity, and exhaustiveness. It rejects a payload enum as a `switch` subject. |
| Declarations and binding | Case ownership, source gating, and edit recovery | PHS publishes a type symbol and keeps variants inside that declaration. Preparation resolves module-gated payload types and records symbol watches. The resident fixture checks case reorder, incomplete match after a case is added, provider deletion, failed retries, and recovery against fresh C++ emission. |

## Compiler-stage record

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|---|
| Variant inventory and layout | Runtime metadata supplies built-in identity, availability, scalar conversions and the `enum_payload` declaration capability. The source declaration supplies cases and their position types. | [Enum syntax](../../../../compiler/03_parse/enums.php) retains unbacked PHS variant cases, payload type references and optional declaration names. It checks case-name duplicates and rejects a mixture of backed cases and payloads or methods. | The [payload enum declaration](../../../../compiler/03_parse/structures/enums.php) owns the variants. The normal nominal type publication makes them reachable through the enclosing enum symbol. | [Record preparation](../../../../compiler/types/struct.php#L240) resolves written types and their module availability, then queries the generated grant or checks whether the type is a required application object. | [Layout publication](../../../../compiler/05_backend/lowering/declarations.php#L448) builds the field map and publishes one slot per case position. Narrow integers use a signed word, and floats use binary64. | Both [C++](../../../../compiler/05_backend/emit_cpp/unit.php#L300) and [LLVM](../../../../compiler/05_backend/emit_llvm/unit.php#L158) emit the shared lowered aggregate. The grouped cross-source relay exercises that ABI. |
| Construction, copying and failure | The generated scalar conversion matrix supplies conversion context and checks. The case itself is source-owned. | A qualified name or call retains the case path and written arguments. | [Case resolution](../../../../compiler/04_analyze/prepare/enums.php#L66) and the qualified call resolver watch the nominal enum symbol. Case lookup stays inside the declaration. | [Case call preparation](../../../../compiler/04_analyze/prepare/prepare.php#L4139) settles a specific case plus the conversion for each positional argument. | [Construction](../../../../compiler/05_backend/lowering/records.php#L94) evaluates payloads and prepared conversions in order before stores. [Record value lowering](../../../../compiler/05_backend/lowering/record_values.php#L118) uses ordinary aggregate copies, calls and result destinations for this scalar-only slice. | The [grouped fixture](../../../../compiler/tests/compiler_capabilities/scalar_payload_enums.phs) executes order, copy, by-value calls, result selection, and checked failure on C++ and LLVM. |
| Pattern selection and local binding | Payload bindings reuse the already prepared scalar type and its ordinary operators. Variants carry source tags. | [Match label parsing](../../../../compiler/03_parse/parser.php#L743) converts a PHS case call in label position into an ordered binding pattern. | Arm bindings are local to the result expression. The match observes the enum symbol, including changes to the complete case set. | [Match preparation](../../../../compiler/04_analyze/prepare/prepare.php#L730) checks nominal identity and coverage, settles bindings per position, and selects the result type. | [Match lowering](../../../../compiler/05_backend/lowering/selection.php#L359) snapshots the subject, compares the tag and projects the selected binding fields through the published slots. | The group checks a single subject effect, multiple bindings, grouped bare labels, mixed scalar types, a same-enum result, and a foreign-case rejection. |
| Incremental recovery | Runtime metadata stays fixed through these source edits. | Only the provider's source and declaration are rebuilt; the caller AST is retained. | Replacing or removing the provider invalidates bodies watching the enum type entry. | Case coverage and argument bindings are checked again before publication. | A case reorder regenerates the affected lowered code. Failed preparation preserves the last published output. | The [resident fixture](../../../../compiler/tests/compiler_capabilities/scalar_payload_enums_incremental.php) compares successful revisions to fresh C++ bundles and checks recovery and no-op reuse. Runtime and LLVM IR verification use the grouped fresh builds. |

## Follow-up candidates

| Finding | Disposition |
|---|---|
| Record preparation listed the built-in types that an enum case could carry. | Complete. Built-in admission uses the generated `enum_payload` grant. The existing required application object rule still applies. The grouped tests check that `uint16` requires the numeric module and that the module does not admit `int8` or `uint32` payloads. |
| Layout publication, construction, and match binding repeated field and transport selection. | Complete. Layout publication supplies the field, representation and operand strategy for each case position. Construction uses the published strategy with the prepared conversion and settles operands before storing. Match bindings use the same slot to project the field. The redundant narrow-integer branch is gone. |
| Payload lookup, match admission, and lowering recognize the payload enum declaration directly. | Review the variant-selection contract when auditing additional payload families. The current trace distinguishes nominal case identity and typed binding from layout and lifetime. |

Strings and required objects remain with the allocation and record audits.
Collection, carrier, and other intersections stay in the
[cross-family ledger](../cross_family_ledger.md#scalar-payload-enums).

## Verification

Seven focused CTest checks passed locally. The scalar payload enum group passed
in 2.02 seconds in isolation, including C++ and LLVM execution, LLVM IR
verification, PHS preparation diagnostics, and resident C++ recovery. The
existing mixed-payload regression also passed. Its isolated runs took 3.33
and 3.17 seconds. The full suite remains unverified because dev002 did not
resolve.

The slot refactor produced byte-identical lowered IR, C++ and LLVM output on
the scalar and existing mixed-payload fixtures. The resident test now also
widens one payload from `byte` to `uint16` and compares the regenerated
output with a fresh compilation.

The admission refactor passed six focused checks, including generator validation
of added, omitted and invalid grants, and PHS recovery after disallowed type edits.
