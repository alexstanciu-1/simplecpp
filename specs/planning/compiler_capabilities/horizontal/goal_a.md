# Goal A — eager compounds and updates

Doc Status: planning

Reviewed 2026-12-16 against the [horizontal audit](README.md) committed in
`06f9383b5`. The original evidence is retained for comparison.

## Seven slices

1. Updated the [result contract](../../../carrier_slice.md#implicit-checked-payload-access)
   and [scalar rules](../../../compiler_scalars_v0_2.md#php-carrier-operands-and-writes)
   before changing preparation. The scope is PHP locals and writable parameters.
2. Kept replacement permission on the destination. The RHS uses the ordinary
   checked operand query after result projection. A failed result, either
   sentinel or an absent nullable payload stops the operation.
3. Derived nullable write publication from the configured operand strategies
   and owned storage lifecycle. Publication still depends on the loaded profile.
4. Delegated eager compounds to the payload, retaining its execution type,
   conversions and checked write-back. Results remain read-only. Plain assignment
   and lazy coalescing retain their previous rules.
5. Preserved width for prefix and postfix steps. An eligible nullable local can
   produce its old or new nullable value in whole-RHS positions. Parameters
   remain statement-only.
6. Reused scalar lowering for promoted nullable writes and threaded prepared
   extraction through direct and staged string append. No emitter or ABI changes.
7. Added [prepared fact checks](../../../../compiler/tests/compiler_capabilities/carrier_admission.php)
   and [grouped native cases](../../../../compiler/tests/compiler_capabilities/numeric_payloads.phs).
   A missing left payload suppresses the RHS. In the narrowing failure case
   the RHS prints M once and writes 7. The finalizer observes 7.

## Replay on dev002

Ran the [same scripts](README.md) in a separate evidence directory, including
the I/O build. Compared rows by case ID. These sets overlap.

| Evidence | Before | After |
|---|---|---|
| 624 writes | 311 native matches, 188 preparation rejections, 125 lowering failures | 339 native matches, 160 preparation rejections, 125 lowering failures |
| 146 cross-family probes | 97 native matches, 42 preparation rejections | 100 native matches, 39 preparation rejections. The 2 lowering and 5 LLVM failures remain |
| 46 standalone applications | 25 dual passes | 27 dual passes. Both numeric.write and numeric.step print 5 for nullable int32 |
| Main matrix, owners and I/O | 1,679 matrix rows including 35 runtime checks, 12 owner probes, 4 I/O probes | Identical observations |

All 28 write changes are nullable byte locals and references. For each place,
`+= -= *= /= %=` printed 6, 2, 8, 2, 0. Bitwise AND, OR, XOR printed 0, 6, 6.
Shifts printed 16 and 1. Both step forms printed 5 for increment and 3 for
decrement. Byte power assignment still rejects under the payload contract.
The three cross-family changes were `4.write-byte`, `4.step-byte` and
`4.rhs-assign-?byte`, printing 5, 5 and 6 on both backends.

Default CTest passed 948 of 973 with the same 25 failing names as the baseline.
All 22 capability tests passed separately. The numeric group took 1.36 seconds
in isolation. Generator tests and freshness checks for 39 artifacts passed.

## Dispatch and limits

PHP token counts across changed implementation files exclude tests. Handwritten
compiler if/elseif counts rose from 497 to 500 and instanceof from 418 to 419.
Generator if counts stayed at 14. Generated carriers retained 8 ifs and 47
matches. The sole generated difference was four more uses of the same writable
trait, from three to seven. The compiler grew by nine lines net. No per-width
operator cases were added.

The nonlocal path still limits narrow updates and uses the old RHS policy.
Review that restriction with field lowering, including receiver selection,
aliasing and failed write-back. The 125 existing failures remain open.
