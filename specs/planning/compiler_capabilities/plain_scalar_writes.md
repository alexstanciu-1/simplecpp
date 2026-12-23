# Goal 3 — Plain scalar writes across nine destinations

Doc Status: planning

2026-12-17 · Compiler at `209da5043` · [PHP table](../../../compiler/tests/compiler_capabilities/scalar_writes/plain.php) · [Replay](../../../compiler/tests/compiler_capabilities/scalar_writes/README.md#complete-plain-scalar-table) · [Pilot](scalar_writes_pilot.md)

## Result

All 9,801 PHS decisions matched on dev002. Each destination had the same
580 admissions and 509 preparation rejections. All 5,220 admitted programs
matched their independently specified exit status, stdout and stderr on
each backend. No compiler or source contract change.

| Form | Decisions | Expected and observed preparation rejections | Native matches per backend |
|---|---:|---:|---:|
| Ordinary replacement | 729 | 648 | 81 |
| Arithmetic including remainder | 3,645 | 1,350 | 2,295 |
| Power | 729 | 216 | 513 |
| Binary bitwise | 2,187 | 1,026 | 1,161 |
| Shifts | 1,458 | 576 | 882 |
| Concatenation | 729 | 729 | 0 |
| Prefix and postfix steps | 324 | 36 | 288 |
| **Total** | **9,801** | **4,581** | **5,220** |

The six binary rows cover all 81 ordered pairs per spelling and destination.
Steps use one operand. The 12 compound spellings account for 8,748 decisions.
The nine identities are int, byte, int8, int16, int32, uint16, uint32, float
and bool. Optional widths select the numeric profile. The nine destinations
are a local, writable reference parameter, inline struct field, value-class
field, ordinary class field, explicit shared and unique struct fields, static
property and qualified namespace global.

## Why the distinctions matter

- [Ordinary assignment](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14)
  requires canonical identity. A typed initializer and a compound write-back
  have separate conversion permissions. Every binary RHS is a typed helper
  call with an observable marker, preventing a literal from disguising this boundary.
- The [promotion rules](../../numeric_module.md#integer-arithmetic-and-comparison)
  preserve equal integer widths and widen eligible mixed pairs. The current
  unsigned restriction applies to operations needing a common domain.
  For example, uint16 plus byte cannot use ordinary compound addition.
  [Power](../../integer_power.md) widens both to int64 and checks the store.
  A shift instead keeps uint16 and takes its count independently.
- [Floating operations](../../compiler_scalars_v0_2.md#numeric-power-and-remainder)
  convert an integer RHS for ordinary arithmetic and retain the integral
  exponent for power. Floating results cannot write back implicitly to
  integers. Bool supports replacement, with no arithmetic or step capability.
- The same expectations apply across places. Each source passes through
  parsing, publication and preparation. The observer checks target span on
  rejection, operator and fixity, and applicable execution and conversion
  facts. Lowering must succeed for each admission. Both grouped builds
  then run each witness separately. LLVM modules pass opt verification.
- Every successful binary case prints exactly one RHS marker before the
  observed final value. Integer operands 10 and 3 distinguish AND, OR and XOR.
  Fractional floating examples distinguish integer truncation. These strengthen
  the earlier [pilot](scalar_writes_pilot.md) while preserving its original inputs.
  All 1,665 overlapping plain decisions agree on profile, rejection and facts.

## Gaps to review

1. **Boundary values and failure effects.** This is exhaustive over the declared
   type, operator, destination and statement axes with one input per cell.
   Successful inputs deliberately fit. Add representative negative signed
   operands, width extremes, invalid counts, zero divisors, rounding and
   checked write-back failures. Check RHS mutation and surviving storage as
   specified by [compound ordering](../../expression_evaluation.md#compound-updates--2026-10-10).
   The separate pilot already covers some failures.
2. **Carrier delegation.** Reuse the payload decision with independent read,
   presence, replacement and result state controls. A shared record receiver
   here still holds a plain scalar field. Nullable destinations, nullable
   operands and result alternatives need their own evidence.
3. **Other contexts.** No inference about consumed steps, for headers, value
   parameters, worker restrictions, visibility, repeated receiver selection,
   or incremental edits follows from this statement table. The focused
   fixtures and pilot cover subsets separately.
4. **Stage depth.** Publication and lowering are success gates. The harness
   does not independently assert binding identity, the lowered instruction
   sequence, or each intermediate side effect. A common diagnostic for
   unsupported compounds establishes rejection at the target, without
   distinguishing every internal cause.

## Evidence

dev002 used PHP 8.5.12, Clang and LLVM 18.1.3, C++23, libc++ and -O0.
The runner generated inputs under private temporary directories and used
six concurrent batches per backend. The review rechecked the frozen
expectations and input fingerprints. The original pilot also passed all 2,561
stage checks and 2,009 native executions per backend, including the 702-case
baseline. SHA-256 digests for the plain table follow.

| Artifact | Digest |
|---|---|
| Stage outcomes | `fdf2d9422063bbb2554aec1d6a3291eff715488341d2fb3a815f5ffc01fb8295` |
| C++ and LLVM outcomes, identical | `7013fcc454653780aaa3a116f603e11a599c229099bc41f9163bc98fbf7dc6a6` |
| Runtime archive | `d2082b9eb629d16f16dc4ceea84940a54cca9733582237cfe24fcc7308fcc876` |
