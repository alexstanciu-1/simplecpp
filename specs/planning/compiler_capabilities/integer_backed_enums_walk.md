# Integer-backed enum audit walk

Doc Status: planning

[Family matrices](matrices/README.md) · [Stage checklist](audit_checklist.md) · [Cross-family ledger](cross_family_ledger.md)

Start with the three facts that an enum consumer can need. The declaration
establishes nominal identity. The source backing determines the integer type
exposed by `enum_value`. The chosen layout determines storage and native
transport. For omitted backing or explicit `int`, the source backing is
int64 while the storage can be compact. An explicit fixed-width backing
selects that exact representation. [Backed enum contract](../../compact_layout_types.md#backed-enums)

Review the plain integer-backed family first. Trace the enum side of published
field, carrier, and collection interactions and link to their owners in the
ledger. String-backed and payload enums have separate audit passes.

## Family matrix walk

| Area | Capability or boundary to trace | Representative checks |
|---|---|---|
| 1. Types | Nominal identity, case values, source backing, compact and fixed layout, and module availability | Compact signed and nonnegative domains, a width threshold, a fixed-width boundary and an out-of-range case |
| 2. Operators | Same-enum equality and strict identity, and rejection of numeric operators on the enum itself | Two enums with the same backing and case value, plus a plain backing integer |
| 3. Casts and conversions | Enum identity, backing projection and membership-checked lookup | Check written casts and typed assignment independently. Verify `enum_value`, `enum_from_value`, unknown-value failure and any published try-lookup path |
| 4. Calls | Nominal argument and result binding, case defaults, enum methods and helpers, and exact reference admission | Cross-file value round trip, omitted case default, and wrong-enum argument with the same backing |
| 5. Storage, access, and lifetime | Local values and copies, fields and defaults, temporary and ABI layout | Verify which writes and places preparation admits. Trace existing nullable and indexed intersections through to their shared ledger entries |
| 6. Control structures | Nominal `switch` and `match` labels, exhaustive match, arm result identity and evaluation order | Reject a foreign case with the same backing value. Check one subject evaluation, a dropped case and invalidation after adding a case |
| 7. Declarations and binding | Case and enum publication, imports, visibility, duplicate handling, dependencies and recovery | Change a case value or layout, delete a case or whole declaration, and restore it. Compare recovered output with fresh compilation |

## Stage trace for each row

1. **Metadata and generation.** Identify the generated integer candidates and
   representation facts, then follow how the source declaration supplies
   nominal identity and cases.
2. **Parsing.** Check each applicable flavor's enum declaration, backing
   annotation and qualified case syntax. Identify what the AST retains before
   case validation or layout selection.
3. **Symbol collection and publication.** Trace the enum symbol, case scope,
   imports and cross-file dependencies. Check which consumers watch the enum
   declaration or its published signature.
4. **Preparation.** Check range and duplicate diagnostics, layout selection,
   exact case and type binding, and each prepared operation or call.
5. **Lowering.** Follow the prepared nominal binding and storage layout to
   comparisons, dispatch, copies, calls and lookup. Record any path that
   re-derives admission or layout from the backing or a concrete type name.
6. **Emission.** Check native enum storage and cross-file signatures on C++
   and LLVM where supported. Verify values and diagnostics with executable
   evidence and record any backend-specific coverage limit.

Start with the [existing enum proofs](../../../compiler/docs/enums.md#verification)
and [integer layout evidence](integer_finish_scope.md#closeout-evidence).
Put any new grouped fixtures in the [capability test folder](../../../compiler/tests/compiler_capabilities/README.md).
The matrix should record the source flavors and backends actually checked.
Close each row with evidence, an explicit boundary, or an owner for any open
interaction. Bring source-contract decisions and implementation proposals
back after the audit.
