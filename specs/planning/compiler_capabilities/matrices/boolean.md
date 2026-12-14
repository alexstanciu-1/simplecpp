# Boolean scalar matrix

Doc Status: planning

[Basic Types audit walk](../basic_types_walk.md) · [Scalar contract](../../../compiler_scalars_v0_2.md)

Reviewed at `084973b55` with the grouped capability fixture. The default-runtime
registration resolves source `bool` to the canonical `bool_t` type. A numeric
value in a condition follows the condition rule for its own type.

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Identity, representation, literals and constants | Generated keyword literals, inferred local and storage traits. Authored constants retain their boolean identity; bool has trivial scalar copy semantics. |
| Operators | Logical evaluation, short-circuiting, comparison and numeric admission | Same-type equality and strict identity follow the generated rules. Boolean arithmetic rejects in preparation. [Logical fixtures](../../../../compiler/tests/logical.php) cover short-circuiting, order and rejection. |
| Casts and conversions | Explicit conversions, destination rules and condition truth testing | See the [boolean/numeric interaction](../cross_family_ledger.md#boolean-and-numeric-scalars). Generated code still expands the integer-to-bool family into per-source predicates in preparation. |
| Calls | Value and reference binding, defaults and runtime transport | Boolean parameters and results use the normal source signature contract. The grouped fixture verifies bool defaults at a typed boundary, bool argument/result transport and single execution of a call in a lazy condition. |
| Storage, access, and lifetime | Locals, fields, globals, temporaries and published collection boundaries | Bool supports scalar fields, static storage and the published bool vector read/assignment path. Bool vector increment rejects in preparation. Collection-wide operations and carrier lifetimes stay with those passes. |
| Control structures | Conditions, short-circuit selection, loop guards and returns | Bool is a direct condition and is the required operand type for Python logical operators. PHP boolean condition `match(true)` executes lazily; ordinary bool value `match` lacks constant-label dispatch. |
| Declarations and binding | Aliases, type-use contracts and publication | Named type and storage identity remain distinct from the native helper representation. Logical fixture edits, error recovery and fresh equivalence cover affected references and unchanged caller syntax. |

## Compiler stage record

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|---|
| Identity and declarations | The generated definition owns keyword literal, storage and default traits. | Flavor grammar creates keyword literal nodes and typed declarations. | Authored declarations enter the file or member scope. A literal contributes no declaration. | Type resolution selects bool identity and the literal handler attaches its value. | Lowered bool storage and private word transport preserve true/false. | [Grouped fixture](../../../../compiler/tests/compiler_capabilities/floating_boolean.phs) covers passing and storing booleans. [Generated type](../../../../compiler/generated/types/bool.php) records the canonical mapping. |
| Logic, equality, selection | Bool identity is the condition rule. Comparison groups independently grant equality and strict identity. | Logical spellings and precedence map to shared nodes. The parser distinguishes the literal condition form of match. | Operand and arm references belong to their enclosing scopes. | Shared preparation checks all operand types and binds names even when a branch will be skipped at runtime. Python logical operands require bool. | The selection path emits branching for short-circuit and lazy arms. Bool comparisons remain separate from numeric promotion. | [Logical fixtures](../../../../compiler/tests/logical.php) and the [grouped fixture](../../../../compiler/tests/compiler_capabilities/floating_boolean.phs) for one evaluation and lazy selection on C++ and LLVM. |
| Conversion and call transport | Family conversion recipes authorize typed and explicit numeric boundaries. Concrete generated preparation conditions enumerate members even when they share the same rule. | Cast targets, calls, and typed arguments retain their source context. | Function signatures and argument expressions use the normal symbol and reference indexes. | Conversion and call binding settle direction, context and result identity. Arithmetic admission remains independent. | Conversions consume the selected rule. Bool-to-number constructs zero or one; numeric-to-bool compares against zero. | [Family conversions](../../../../compiler/tests/family_conversions.php) and the [grouped fixture](../../../../compiler/tests/compiler_capabilities/floating_boolean.phs) for runtime conversion and rejected arithmetic. |
| Storage and lifetime | Bool storage is admitted by scalar declarations; indexed capabilities come from each collection provider. | A field, static member or indexed target retains its receiver or qualifier. | Publication retains the exact declaration and type behind each named slot. | Writable-slot and conversion checks apply before assignment. Numeric update admission rejects bool elements. | Scalar slot writes use bool representation. Published vector writes follow the collection path. | Grouped fixture covers instance and static fields on both backends. [Collection traversal](../progress.md) is a later family concern. |
