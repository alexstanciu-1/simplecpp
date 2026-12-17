# Goal 2 — Scalar write pilot

Doc Status: planning

2026-12-16 · [Architecture](coverage_architecture.md) · [PHP runner](../../../compiler/tests/compiler_capabilities/scalar_writes/README.md) · [Rules](../../../compiler/tests/compiler_capabilities/scalar_writes/rules.php)

Scope is PHS at `df93da60c`. The [scalar contract](../../compiler_scalars_v0_2.md)
owns activation, same-identity replacement, promotion, steps and write-back.
[Power](../../integer_power.md), [evaluation](../../expression_evaluation.md),
[global storage](../../namespaces_v0_2.md) and [carrier access](../../carrier_slice.md)
supply the operation and effect boundaries. No compiler or language changes.

## Decisions and evidence

| Partition | Programs | Preparation rejection | Native per backend |
|---|---:|---:|---:|
| Original [write sweep](horizontal/writes.py) | 702 | 0 | 702 |
| Nine scalar identities × nine destinations × 17 spellings | 1,377 | 261 | 1,116 |
| Numeric profile disabled | 5 | 5 | 0 |
| Twelve ordered distinct core pairs × twelve compounds | 144 | 110 | 34 |
| Forbidden ordinary replacements to and from int | 144 | 144 | 0 |
| Observable string and nullable replacements | 45 | 0 | 45 |
| Present and absent lazy writes with counted fallback | 72 | 0 | 72 |
| Consumed nullable prefix and postfix steps | 12 | 0 | 12 |
| Consumed plain scalar prefix and postfix steps | 36 | 32 | 4 |
| Boundaries, wrapping, missing payload, aliasing and result RHS | 24 | 0 | 24 |
| **Total** | **2,561** | **552** | **2,009** |

These are witness counts. Several witnesses exercise the same decision.
The 702 baseline IDs and stage sources match the original ordered SHA-256
`807efe6385de7e86cc2da9f3207e57753dc7128d0a47203673a5ea5f2c084a54`.
Native observations add a read of the final destination. Independent variants
cover all 63 previously indistinguishable plain stores and all 36 lazy slots.
The same-type scalar partition supplies the int and float replacements.

The existing combination experiment contributed the idea of deterministic
ordered pairs, context templates, readable IDs and single-case replay.
Its launcher and generated cases are unnecessary. The earlier conformance
matrix agrees on all 192 local core compound decisions and 32 step decisions,
including execution and conversion columns where populated. The remaining
matrix compound and step rows involve string or null. No counts are added
for this overlap.

## What was observed

- Reconciled the nine published identities and their numeric gates. The pilot
  uses the [current byte alias rule](../../numeric_module.md#current-migration-status--2026-11-06).
- On dev002, C++ and LLVM each passed 2,009/2,009 expected native cases.
  This includes 1,997 normal exits and 12 checked failures. Every emitted LLVM
  module passed opt verification. The final review matched both outcome files
  byte for byte and verified saved inputs against the current catalog.
- All 2,561 stage outcomes matched on dev002. The 1,665 same-type, mixed and
  forbidden replacement rows inspect the parsed operator and target span.
  Admitted rows check prepared operation and applicable conversions or fixity.
  Rejections in these rows require the intended preparation diagnostic inside
  the target. Other negatives check stage and reason.
- The 12 expected native failures distinguish checked overflow, empty reads,
  failed result access, division by zero, negative exponent, shift bounds and
  retained RHS effects. The alias controls distinguish saving the old value
  before the call from rereading it and overwriting a side effect on failure.
- Fault controls cover a missing rule, overlap, dropped witness, reversed
  conversions, wrong diagnostic or location, missing backend, blocked build,
  missing RHS effect, eager fallback and stale inputs.

## Remaining gaps for review

1. **RHS coverage.** The full nine-place table uses same-type operands.
   Distinct core pairs use locals. Optional width pairs, different unsigned
   widths, mixed signedness, nullable and result states need explicit
   interaction rows. The [temporary unsigned restriction](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14)
   makes a single generic narrow-integer answer unsafe.
2. **Observability.** Four and two give identical answers for some operators.
   The AST checks detect spelling mistakes, but a backend replacing OR with
   XOR could pass. Use distinguishing bit patterns and non-integral floating
   values, plus failure and recovery paths. Presence and absence have both
   been exercised. Present zero, false and empty strings deserve separate rows.
3. **Storage and effects.** Expand consumed field expressions, value parameters,
   for headers, receiver replacement, unsafe unique RHS, immutability and
   cross-file globals. Existing [field](../../../compiler/tests/compiler_capabilities/scalar_field_writes.phs)
   and [global](../../../compiler/tests/compiler_capabilities/global_writes.phs)
   fixtures supply examples. A fixture pass alone does not close individual cells.
4. **Stage depth.** Symbol publication and lowering are success gates. We have
   no independent binding identity or lowered control-flow assertion here.
   The publication check covers declared members only. It cannot discover an
   additional scalar family automatically. The pilot does not test incremental edits.
5. **Scope.** Keep uint64 arithmetic, generic and collection interactions,
   mixed/dynamic and other source flavors outside this claim. Extend the
   domain explicitly before changing any denominator.

## Reproduction

Use the [runner commands](../../../compiler/tests/compiler_capabilities/scalar_writes/README.md)
with PHP 8.5.12 and Clang/LLVM 18.1.3, C++23, libc++ and -O0 on dev002.
The configured runtime publication there differs from the local checkout in
some generated modules. The handwritten compiler PHP, runtime metadata and
generated int64, uint8 and float64 definitions matched. Both checkouts passed
the nine-identity check. No full default-suite run was requested for this pilot.

| Artifact | SHA-256 |
|---|---|
| Stage outcomes | `d59dd60ea53ec4141e6062f3e93c78d7ed3eccde02eb7e916116673152192409` |
| Native outcomes on each backend | `796607333230ea2cf76b125b3e7aeb911b67368ab8b2e0d8de5cc39f3cefa80f` |
| Runtime archive | `d2082b9eb629d16f16dc4ceea84940a54cca9733582237cfe24fcc7308fcc876` |
