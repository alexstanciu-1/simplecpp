# Integer-backed enum matrix

Doc Status: planning

Reviewed at `277bc8600` with the grouped capability fixture. [Audit walk](../integer_backed_enums_walk.md) ·
[Backed enum contract](../../../compact_layout_types.md#backed-enums) · [Existing enum proofs](../../../../compiler/docs/enums.md#verification)

## Family coverage

| Area | Capability or boundary | Finding and evidence |
|---|---|---|
| Types | Nominal identity, source backing, compact or fixed storage | Source declarations supply nominal identity. Omitted backing and `int` expose int64 and use generated compact candidates. Explicit fixed-width backing selects the declared layout, including explicit `int64`. The numeric module gates explicitly written optional widths. The active backing domain excludes transport-only `uint64`. |
| Operators | Nominal equality, strict identity and backing-value ordering | Same-enum comparisons use the existing integer predicates and three-way strategy. Cases of different enums cannot compare even with identical backing values. Arithmetic, bitwise operations and implicit integer conversion remain unavailable. |
| Casts and conversions | Identity, backing projection and membership lookup | The supported bridge is `enum_value` and `enum_from_value`. Plain enum values do not automatically convert to integers, and numeric destinations do not accept enum values through implicit conversion. Integer lookup checks the full argument value before narrowing to an enum representation. `enum_try_from_value` is a string-backed boundary. |
| Calls | By-value arguments and results, reference identity, defaults and methods | Prepared source signatures preserve the nominal case type. Direct enum calls can transport a private normalized word. Existing enum default and method suites cover their published syntax and binding. The new fixture checks a cross-file default, copy/return, and an exact writable reference. |
| Storage, access, and lifetime | Locals, inline fields, namespace globals and copy semantics | Inline fields use prepared enum layout. Copying an inline record preserves enum values independently. A qualified case initializes typed or inferred namespace storage. Reads preserve nominal identity. Static enum properties remain a separate boundary. Nullable and collection storage remain with their family owners. |
| Control structures | Nominal labels, evaluation, and exhaustiveness | Integer-backed enum dispatch checks exact case identity. The fixture checks one subject evaluation, a default-free match returning the same enum, a foreign case with an equal tag, and failure after a case is added. |
| Declarations and binding | Case uniqueness, imports, publication and incremental recovery | One enum declaration owns case names and duplicate chains. Preparation watches the stable symbol and settles layout before dependent signatures and bodies. Existing coverage includes C++, PHP and JS declaration and recovery paths. The new PHP fixture checks compact-width changes, exhaustive-match invalidation, declaration deletion and fresh-equivalent recovery. |

## Compiler-stage record

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission and permanent evidence |
|---|---|---|---|---|---|---|
| Identity and representation | The generated integer registry orders compact candidates by width and range. The enum and case inventory come from source. | The [enum parser](../../../../compiler/03_parse/enums.php) retains the backing reference, case initializers, and method syntax. | Cases live in the enum's case index; the enum uses the ordinary type symbol namespace. | [Declaration preparation](../../../../compiler/04_analyze/prepare/enums.php#L10) resolves the backing, checks duplicate names and values and range, and publishes distinct backing and storage facts. | [Layout selection](../../../../compiler/05_backend/lowering/declarations.php#L862) consumes generated integer representation facts. Prepared enum tags are carried in private word operations where appropriate. | [Original width and declaration fixtures](../../../../compiler/tests/enums.php) and the [grouped fixture](../../../../compiler/tests/compiler_capabilities/integer_enums.phs) verify compact signed/nonnegative and fixed-width layouts. |
| Comparison and case selection | The nominal enum definition supplies equality, ordering and a constant-dispatch capability. Integer representation describes the tag. | Qualified case references and selection arms retain their own AST forms. | Case references observe the enum's stable symbol. Exhaustive matches watch the declaration so a newly added case invalidates them. | The enum definition enforces same-type comparisons. Selection checks exact labels and exhaustive coverage. | Comparisons and dispatch use the prepared tags. One subject snapshot serves all arms. | The grouped fixture checks signed extrema, unsigned and compact fields, operand order, mixed-type rejection, equality, selection and exhaustiveness after edits. Both C++ and LLVM execute the valid cases. |
| Binding and lookup | Each enum publishes its own immutable helper signatures and its case inventory. The signed-word representation transports eligible integer lookup arguments. | Written calls retain their operands and the enum type marker for lookup. | Helper uses observe the enum declaration, and defaults observe their resolved case through the callable signature. | [Helper preparation](../../../../compiler/04_analyze/prepare/prepare.php#L3887) resolves the nominal target and records the argument conversion. Member/default binding uses the existing callable rules. | Membership and name lookup share published case data and reuse their generated bodies. Membership checks the converted full `int64` before storing an enum value. | The grouped fixture checks repeated lookup across source units, a fixed uint32 maximum and two out-of-range arguments that would otherwise wrap to zero. [Lookup fixtures](../../../../compiler/tests/enum_from_value.php) cover the eligible integer widths and publication. |
| Namespace global initialization | The nominal enum uses the integer range capability to admit storage. Its selected case comes from source declarations. | The global initializer retains a qualified case reference. | The global watches the enum declaration, and readers watch the global symbol. | Preparation settles the exact nominal type and full tag before any body reads the slot. | A definition in the declaring source initializes a private signed word. Other units import and load that storage. | The grouped C++ and LLVM fixture executes typed and inferred globals. Resident C++, PHP and JS frontend checks cover a case edit, missing case or provider, and fresh-equivalent recovery. |
| Fields, copies and native calls | Fields use prepared enum storage. Source signatures and private call transport have separate roles. | Local declarations, fields, defaults, and call arguments keep the written enum type or case. | Field defaults watch the case's declaring enum. Signature observers consume the published nominal declaration. | Exact enum identity governs assignment, argument binding, and reference eligibility. | Inline field access uses the prepared layout. Private call transport can normalize to a word while source references remain typed. | The grouped fixture verifies layout sizes, independent inline copy, default, return, and writable reference. Existing [field](../../../../compiler/tests/enum_fields.php) and [default](../../../../compiler/tests/enum_defaults.php) suites establish other flavors and recovery cases. |
| Incremental invalidation and recovery | Generated storage candidates stay fixed while source case ranges and dependencies change. | An unchanged caller retains its AST when the provider is edited. | Case replacement, deletion and new cases publish changes on the observed enum symbol. | Dependent layout, signatures, and exhaustive match facts are checked again. | Failed preparation does not replace the previous emitted bundle. Recovery consumes the new prepared facts. | The [grouped incremental regression](../../../../compiler/tests/compiler_capabilities/integer_enums_incremental.php) checks width change, exhaustive-case addition, deletion, two failed retries, recovery versus fresh output, and a no-op run. |

## Closeout and remaining boundaries

| Finding | Disposition |
|---|---|
| Integer lookup admission and signed-word transport shared a range constraint. | Complete. Both use the same integer domain capability, and lookup lowering consumes the prepared `int64` conversion. The grouped fixture checks that `256` cannot select a byte enum's zero case. [Preparation](../../../../compiler/04_analyze/prepare/prepare.php#L3903) · [Lookup lowering](../../../../compiler/05_backend/lowering/numeric.php#L148) |
| Lookup and case-name lowering built case lists for each call. | Complete. In the repeated-call fixture, lowered helper bodies built per backend pass fell from 11 to 6. Emitted C++ switch bodies fell from 11 to 8. LLVM already deduplicated the six emitted adapters across source units. [Published lookup data](../../../../compiler/05_backend/lowering/declarations.php#L254) |
| Namespace-global admission for an integer-backed enum case | Complete. PHP, C++ and JS admit qualified case initializers. String-backed cases, general expression initialization and static enum fields remain outside this slice. [Namespace contract](../../../namespaces_v0_2.md#integer-backed-enum-globals) |
| The compact layout decision distinguishes the written spelling `int` from explicit `int64`. | Intentional source distinction under the compact/fixed backing contract. Record it separately from semantic type identity and native transport. [Enum preparation](../../../../compiler/04_analyze/prepare/enums.php#L55) |

The [ledger](../cross_family_ledger.md#integer-backed-enum-representation) carries
the record, carrier and collection boundaries to their owning passes.

## Verification

The audit passed thirteen local CTest checks. The closeout passed twenty-four
focused checks, including grouped C++ and LLVM execution and IR verification,
existing enum and namespace regressions, and the C++ partitioner. The group
checks fresh-equivalent resident output after case or provider edits in the
PHP, C++ and JS source flavors. The grouped test passed in under three seconds
in isolation.
The original closeout could not resolve dev002. The ordering replay below supersedes that limitation.

## Ordering replay against c5970f0f3

On dev002 all 24 capability tests passed. The integer enum fixture took
1.36 seconds in isolation. The default suite passed 950/975 with the same
25 failing names as the baseline. The [cross-family sweep](../horizontal/cross.py)
added one runtime pass, `2.enum-order`, printing `true` on both backends.
All 110 prior runtime observations and the separate PHS matrix, owner and
standalone observations stayed unchanged.

The [grouped fixture](../../../../compiler/tests/compiler_capabilities/integer_enums.phs)
covers all five ordering operators, reversed declaration order, signed extremes,
unsigned and compact fields, and ordered single evaluation. A separate optimized
probe checked seven comparisons per fixed integer width in PHP, C++ and JS syntax
on both backends. All seven widths passed. Each LLVM program shared one three-way
adapter across the enum widths and an ordinary integer comparison. Relational
branches used direct integer predicates. No generated dispatch changed.
