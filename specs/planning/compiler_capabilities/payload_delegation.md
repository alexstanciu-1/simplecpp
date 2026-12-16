# Payload delegation

Doc Status: planning

Goal 1D follows [lowering representation](lowering_representation.md). Baseline
`77729b39d`. The admitted source forms, generated metadata policy and ABI are unchanged.

## Operation ownership

| Operation | Preparation decision | What remains specific |
|---|---|---|
| Unary and binary payload operators | Ask each operand for checked participation, then let the selected type prepare the operation | Language restrictions, whole-value comparisons and short-circuit evaluation run first |
| Compounds and updates | Query write participation once per operand and apply the payload operation with checked extraction and wrapping | The published PHP write set remains narrower than reads. Indexed updates retain their own admission |
| Presence, truth and coalescing | Observe absence independently of payload truth | A present zero is false and still wins coalescing. A strong owner tests its handle |
| Fields and calls | Use the receiver record for member lookup and writable field checks | Inline values use their own record. Shared receivers retain when necessary. Unique borrows restrict transfers and suspension |
| Equality | Both strong owners compare presence against null in either operand order | Only compatible shared handles compare by allocation identity. Python identity retains its specific rule |
| Conversions and calls | Preserve exact destination and existing extraction, argument and transfer contracts | A borrow cannot authorize a copy, a move or a change in requiredness |
| Weak observations | Keep the control block available for weak operations | Only explicit lock supplies a shared receiver, which can be empty |

[Operand admission](../../../compiler/types/carrier.php) uses the generated read and
write policies. [Strong owner access](../../../compiler/types/struct.php) shares receiver
selection, truth, null comparison and emission. [Expression settlement](../../../compiler/03_parse/structures/expressions.php)
records extraction on the existing conversions. No new per-expression descriptor or cache is required.

## Measurements

These source counts cover the same eight changed handwritten PHP implementation files on both sides.
Categories overlap. They measure static dispatch sites, not executed instructions.

| Measure | Goal 1C | Goal 1D |
|---|---:|---:|
| PHP if and elseif tokens | 1,374 | 1,369 |
| Spaced ternaries | 348 | 341 |
| match tokens | 24 | 24 |
| All instanceof checks | 1,112 | 1,090 |
| Carrier, nullable, record and owner instanceof checks including the new strong base | 166 | 145 |
| Shared and unique concrete instanceof checks | 63 | 54 |
| Generated branches changed | 0 | 0 |
| PHP boot bytes | 15,863,872 | 15,874,552 |
| PHP bytes after loading lowering | 22,101,744 | 22,112,424 |
| Warm retained lowering bytes including IR | 1,288,520 | 1,288,520 |

PHP 8.5 with Xdebug off, equal-length snapshot paths, identical expanded fixture and
collection between runs. Eight preparation probes covering plain and carrier sums,
record reads, presence, selection, null tests, declarations and reset had identical
visit counts and retained bytes. The fixed loading increase is 10,680 bytes.
No runtime speed claim follows from these measurements.

## Verification

- The expanded [grouped fixture](../../../compiler/tests/compiler_capabilities/value_storage.phs)
  ran on C++ and LLVM. C++, LLVM IR and runtime bindings matched the baseline byte for byte.
  [Negative and incremental checks](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php)
  include weak access, owner compatibility, nullable updates and fresh versus resident compilation.
- A temporary PHP-flavor probe compared both operand orders across shared, unique, weak,
  struct, optional class, inline class, nullable integer and null with ordinary equality,
  strict inequality and addition. All 23 prepared plans and 169 rejections matched,
  including execution type, comparison strategy, conversions and diagnostic text.
- The previous 98-case probe retained 78 C++ emissions and 20 preparation rejections.
  All 26 selected modules still emitted on both backends. These are emission checks.
- On dev002 the default preset with 24 jobs passed 947 of 972, with the same 25
  failing test names as Goal 1C. All 21 capability tests passed separately.
  Value storage took 3.50 seconds in parallel and 1.72 seconds in isolation.
  The style checker retained the same 307 existing findings.

## Boundary for generalized results

An admitted success should expose one canonical value. Run its ordinary operation
policy once. Preserve the result protocol for failure, sentinel observations and
consumption. No additional result forms were published. The nullable presence set,
owner joins, requiredness, explicit moves and borrow lifetime rules remain explicit.
