# Family audit matrices

Doc Status: planning

[Program progress](../progress.md) · [Cross-family ledger](../cross_family_ledger.md) · [Conformance baseline](../baseline.md)

| Family | Matrix |
|---|---|
| Integer scalars | [Integer scalars](integer.md) |
| Floating-point scalars | [Floating-point scalars](floating_point.md) |
| Boolean scalars | [Boolean scalars](boolean.md) |
| Null | [Null](null.md) |
| Void | [Void](void.md) |
| Never | [Never](never.md) |
| Integer-backed enums | [Integer-backed enums](integer_backed_enum.md) |
| Payload enums with Basic scalar payloads | [Scalar payload enums](scalar_payload_enum.md) |
| Plain inline structs | [Inline structs](inline_struct.md) |
| Owned strings | [Owned strings](owned_string.md) |
| Shared, weak, and unique handles | [Owner handles](owner_handles.md) |

Use the [area and compiler stage checklist](../audit_checklist.md) to expand
the template when a family enters the audit. Split a row when the
contract, admission, representation, or verification differs. Group members
that follow the same rule and record the representative cases and boundaries
used to check it. Track any cross-family interaction once in the ledger and
link that entry from the affected matrices.

Use **Queued**, **Partial**, and **Audited** as defined in the program tracker.
For an audited row, record the conformance finding and the evidence. Record an
explicit contract boundary or deferral where applicable. A confirmed gap links
to its correction item. Track audit status independently from correction status.
Record the permanent fixture, registered test, and capability cases covered.
One fixture can supply evidence for several rows. See the [regression test
procedure](../basic_types_walk.md#permanent-regression-tests).

## Template

Record the reviewed revision, family members, aliases, module and flavor
boundaries, and links to the owning contracts above the table.

| Area | Capability or boundary | Contract and implementation route | Permanent test and coverage | Status or owner |
|---|---|---|---|---|
| Types | Identity, representation, registration | | | |
| Operators | Operator families, result and evaluation rules | | | |
| Casts and conversions | Direction, context, check or conversion strategy | | | |
| Calls | Binding, ABI transport, parameter and result effects | | | |
| Storage, access, and lifetime | Places, access, ownership and cleanup | | | |
| Control structures | Conditions, selection, transfer and persistence | | | |
| Declarations and binding | Aliases, module availability, symbol contracts | | | |

For each applicable capability row, use the stage record below. Keep the
family summary readable by linking to a detailed trace when needed.

| Capability | Metadata and generation | Parsing | Symbol collection and publication | Semantic preparation | Lowering | Emission |
|---|---|---|---|---|---|---|
| | | | | | | |

Close a family pass once each applicable capability and compiler stage has
evidence or a named disposition and each open cross-family dependency has an owner.
