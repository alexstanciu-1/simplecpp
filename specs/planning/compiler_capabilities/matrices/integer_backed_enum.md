# Integer-backed enum matrix

Doc Status: planning

Reviewed at `277bc8600` with the grouped capability fixture. [Audit walk](../integer_backed_enums_walk.md) ·
[Backed enum contract](../../../compact_layout_types.md#backed-enums) · [Existing enum proofs](../../../../compiler/docs/enums.md#verification)

## Family coverage

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Nominal identity, source backing, compact or fixed storage | Source declarations supply nominal identity. Omitted backing and `int` expose int64 and use generated compact candidates. Explicit fixed-width backing selects the declared layout, including explicit `int64`. The numeric module gates explicitly written optional widths. The active backing domain excludes transport-only `uint64`. |
| Operators | Same-enum equality, strict identity and numeric rejection | Enum definitions grant equality and strict identity only for the same nominal type. Equal tags in a second enum confer no equality or arithmetic permission. The grouped fixture checks valid comparisons and rejects a cross-enum identity test. |
| Casts and conversions | Identity, backing projection and membership lookup | The supported bridge is `enum_value` and `enum_from_value`. Plain enum values do not automatically convert to integers, and numeric destinations do not accept enum values through implicit conversion. Integer lookup checks the full argument value before narrowing to an enum representation. `enum_try_from_value` is a string-backed boundary. |
| Calls | By-value arguments and results, reference identity, defaults and methods | Prepared source signatures preserve the nominal case type. Direct enum calls can transport a private normalized word. Existing enum default and method suites cover their published syntax and binding. The new fixture checks a cross-file default, copy/return, and an exact writable reference. |
| Storage, access, and lifetime | Locals, inline fields and copy semantics | Inline fields use prepared enum layout. Copying an inline record preserves enum values independently. Ordinary standalone globals and static enum places remain outside the evidenced declaration surface. Nullable and collection storage remain with their family owners. |
| Control structures | Nominal labels, evaluation, and exhaustiveness | Integer-backed enum dispatch checks exact case identity. The fixture checks one subject evaluation, a default-free match returning the same enum, a foreign case with an equal tag, and failure after a case is added. |
| Declarations and binding | Case uniqueness, imports, publication and incremental recovery | One enum declaration owns case names and duplicate chains. Preparation watches the stable symbol and settles layout before dependent signatures and bodies. Existing coverage includes C++, PHP and JS declaration and recovery paths. The new PHP fixture checks compact-width changes, exhaustive-match invalidation, declaration deletion and fresh-equivalent recovery. |

## Compiler-stage record

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|---|
| Identity and representation | The generated integer registry orders compact candidates by width and range. The enum and case inventory come from source. | The [enum parser](../../../../compiler/03_parse/enums.php) retains the backing reference, case initializers, and method syntax. | Cases live in the enum's case index; the enum uses the ordinary type symbol namespace. | [Declaration preparation](../../../../compiler/04_analyze/prepare/enums.php#L10) resolves the backing, checks duplicate names and values and range, and publishes distinct backing and storage facts. | [Layout selection](../../../../compiler/05_backend/lowering/declarations.php#L862) consumes generated integer representation facts. Prepared enum tags are carried in private word operations where appropriate. | [Original width and declaration fixtures](../../../../compiler/tests/enums.php) and the [grouped fixture](../../../../compiler/tests/compiler_capabilities/integer_enums.phs) verify compact signed/nonnegative and fixed-width layouts. |
| Equality and case selection | The nominal enum definition supplies equality and a constant-dispatch capability. Integer representation describes the tag. | Qualified case references and selection arms retain their own AST forms. | Case references observe the enum's stable symbol. Exhaustive matches watch the declaration so a newly added case invalidates them. | The enum definition enforces same-type comparisons. Selection checks exact labels and exhaustive coverage. | Comparisons and dispatch use the prepared tags. One subject snapshot serves all arms. | The grouped fixture verifies equality, nominal selection results, rejection of a different enum's case, and non-exhaustiveness after adding a case. Both C++ and LLVM execute the valid cases. |
| Binding and lookup | Each enum publishes its own immutable helper signatures; the existing signed-word representation transports eligible integer lookup arguments. | Written calls retain their operands and the enum type marker for lookup. | Helper uses observe the enum declaration, and defaults observe their resolved case through the callable signature. | [Helper preparation](../../../../compiler/04_analyze/prepare/prepare.php#L3887) resolves the nominal target and permitted argument. Member/default binding uses the existing callable rules. | `enum_value` projects backing transport. Checked lookup tests the original integer against case values before publication. | The grouped fixture checks a fixed uint32 maximum lookup and out-of-range rejection without replacing the old case. [Lookup fixtures](../../../../compiler/tests/enum_from_value.php) cover the eligible integer widths and publication. |
| Fields, copies and native calls | Fields use prepared enum storage. Source signatures and private call transport have separate roles. | Local declarations, fields, defaults, and call arguments keep the written enum type or case. | Field defaults watch the case's declaring enum. Signature observers consume the published nominal declaration. | Exact enum identity governs assignment, argument binding, and reference eligibility. | Inline field access uses the prepared layout. Private call transport can normalize to a word while source references remain typed. | The grouped fixture verifies layout sizes, independent inline copy, default, return, and writable reference. Existing [field](../../../../compiler/tests/enum_fields.php) and [default](../../../../compiler/tests/enum_defaults.php) suites establish other flavors and recovery cases. |
| Incremental invalidation and recovery | Generated storage candidates stay fixed while source case ranges and dependencies change. | An unchanged caller retains its AST when the provider is edited. | Case replacement, deletion and new cases publish changes on the observed enum symbol. | Dependent layout, signatures, and exhaustive match facts are checked again. | Failed preparation does not replace the previous emitted bundle. Recovery consumes the new prepared facts. | The [grouped incremental regression](../../../../compiler/tests/compiler_capabilities/integer_enums_incremental.php) checks width change, exhaustive-case addition, deletion, two failed retries, recovery versus fresh output, and a no-op run. |

## Follow-up candidates

| Finding | Disposition |
|---|---|
| Lookup preparation recognizes integer argument types through PHP class `MINIMUM`/`MAXIMUM` constants, while lowering separately checks signed-word transport. | Consider a shared capability for the currently admitted signed-word integer inputs. Preserve the rejection of transport-only uint64 and check the full word before any representation narrowing. [Preparation](../../../../compiler/04_analyze/prepare/prepare.php#L3903) · [Lookup lowering](../../../../compiler/05_backend/lowering/numeric.php#L147) |
| Lookup and case-name lowering build case lists from the declaration when emitting adapters. | Measure repeated work and generated adapter reuse. Evaluate declaration-owned prepared lookup data or a shared helper when multiple consumers repeat that work. [Lookup lowering](../../../../compiler/05_backend/lowering/numeric.php#L147) · [Case-name lowering](../../../../compiler/05_backend/lowering/strings.php#L207) |
| The compact layout decision distinguishes the written spelling `int` from explicit `int64`. | Intentional source distinction under the compact/fixed backing contract. Record it separately from semantic type identity and native transport. [Enum preparation](../../../../compiler/04_analyze/prepare/enums.php#L55) |

The [ledger](../cross_family_ledger.md#integer-backed-enum-representation) carries
the record, carrier and collection boundaries to their owning passes.

## Verification

Thirteen focused CTest checks passed locally, including the new grouped test,
existing declaration and layout tests, native enum lookup/name tests, and
selection regressions. The grouped test covers PHP-flavor source on C++ and
LLVM, with LLVM IR verification and fresh-equivalent PHP bootstrap recovery.
Existing enum fixtures remain the evidence for C++ and JS source flavors.
The full dev002 suite remains unverified because the host did not resolve.
