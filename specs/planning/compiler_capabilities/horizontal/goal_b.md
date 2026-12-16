# Goal B — field writes

Doc Status: planning

Reviewed 2026-12-16 on dev002 against [Goal A](goal_a.md) at `149099f79`.
The [case ledger](goal_b_writes.tsv) joins both runs by case ID. The
[original nine-pass evidence](README.md) remains unchanged.

## Implementation

1. Updated the [scalar](../../../compiler_scalars_v0_2.md#php-carrier-operands-and-writes),
   [result](../../../carrier_slice.md#implicit-checked-payload-access),
   [evaluation](../../../expression_evaluation.md) and
   [static property](../../../static_members_v0_2.md#property-updates--2026-10-07) contracts first.
2. Select the destination once. Retain the shared receiver across RHS effects.
   Reject unsafe unique transfers, replacement or borrowing during the RHS.
   Weak observers still require locking and an eligible writable receiver.
3. Direct instance fields and locals share eager compound preparation.
   Read-only result operands must succeed before payload use.
4. Numeric compounds use the prepared extraction and write-back flags.
   Addressable steps share one width-preserving operation. Prefix and compound
   results snapshot the stored field. Postfix snapshots the old field. Steps
   used as values still require a whole local RHS.
5. Nullable text uses one checked snapshot and the existing nullable text
   store. Plain static append evaluates the qualifier once before RHS effects.
6. Conditional writes select the field and check presence before the RHS.
   The unique receiver stays borrowed through any executed fallback.
7. Removed the separate field step implementation and the nullable append
   adapter. Verified the combined paths with grouped tests and the replay below.

## Write sweep

Run [writes.py](writes.py) with `--native` in a separate evidence directory
using the [audit instructions](README.md). Every emitted case exited zero
with empty stderr and matching expected stdout on C++ and LLVM. The ledger
reports decoded stdout. Rejections carry the preparation diagnostic instead.

| Place | Goal A native | Goal B native | Goal B rejected | Goal B late failures |
|---|---:|---:|---:|---:|
| Local | 73 | 73 | 5 | 0 |
| Writable reference | 69 | 69 | 9 | 0 |
| Inline struct | 35 | 73 | 5 | 0 |
| Inline class | 35 | 73 | 5 | 0 |
| Class | 35 | 73 | 5 | 0 |
| Shared struct | 35 | 73 | 5 | 0 |
| Unique struct | 31 | 73 | 5 | 0 |
| Static property | 26 | 27 | 51 | 0 |
| Total | 339 | 534 | 90 | 0 |

All 339 previous native observations were identical. The 125 late failures
now pass, comprising 120 nullable instance operations, four unique conditional
stores and one static append. Another 70 cases gained admission through the
nullable byte policy, with 14 operations across five receiver forms.

Of the 90 early stops, 49 reject nullable static declarations before testing
the operator. Four reject reference-parameter `??=`. The remaining 37 are
30 floating remainder or power compounds and seven nullable byte power
compounds. The sweep samples statement writes with present initial values.
It does not establish support for arbitrary nested update expressions.

## Verification and cost

The [grouped fixture](../../../../compiler/tests/compiler_capabilities/scalar_field_writes.phs)
adds absent and present stores, owner replacement, aliasing, sentinel failure,
checked narrowing after a mutation, consumed snapshots and static qualifier
effects. The [incremental check](../../../../compiler/tests/compiler_capabilities/value_storage_incremental.php)
changes a declaration under unchanged writes, checks invalidation and deletion,
and compares recovery against fresh output.

The cross-family replay gained two dual native passes, `6.static-text` and
`6.nullable-field`, reaching 102 of 146 with 39 preparation rejections and
five existing LLVM emission failures. The 1,679 main rows, 35 native checks,
12 owner probes, 46 standalone applications and four I/O observations matched
Goal A. These evidence sets overlap.

All 22 capability tests passed separately. The field group took 2.83 seconds
in isolation. Default CTest passed 948 of 973 with the same 25 failing names
as the baseline. All 39 generated artifacts verified.

Across the nine changed handwritten compiler PHP files, PHP token counts
for if/elseif went from 1,577 to 1,579. Instanceof remained at 1,304 and
match at 37. The implementation grew by three lines net. Generator and
generated dispatch were unchanged. This measures source structure, not
runtime speed.
