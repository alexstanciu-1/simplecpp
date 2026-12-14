# Basic and Special Types dispatch cleanup

Doc Status: planning

[Family matrices](matrices/README.md) · [Cross-family ledger](cross_family_ledger.md)

Starting revision `32ae18ea4`. Work through the slices in order. Preserve source
admission, conversion context, native ABI and effect ordering. Bring proposed
source-contract changes back for review before implementation.

| Slice | Handwritten dispatch | Generated predicates | Status and evidence |
|---|---:|---:|---|
| Plain scalar conversion lowering | 11 net `if` branches removed | 0 | Locally verified. The plain tail of `word_operand` went from 5 to 4 `if` branches, the separate narrow-operand helper from 5 to 0, and the participating explicit-cast routes from 7 to 2. Carrier and boxed rules retain their own paths. Checked-byte IR remains available; checked conversions use the prepared source identity for the native binding. The [grouped fixture](../../../compiler/tests/compiler_capabilities/scalar_local_writes.phs) covers unsigned-to-signed checks, truncation, boolean conversions and unchanged storage on failure on both backends. Existing cast and conversion fixtures passed. |
| Floating-point operations and conditions | 2 fallback branches removed; 1 prepared strategy selection extended | 0 | Locally verified. Carrier-fed floating arithmetic and three-way comparison use the same prepared native strategy as plain operands. Conditions use floating representation for bit transport and the existing truth hook. The two operation fallbacks disappear from expression and operand lowering. Existing mixed, floating and carrier regression checks passed. |
| Generated cast admission | 0 in shared compiler dispatch | 76 → 32 admission guards; 34 → 13 nested constant-proof checks | Locally verified. The generator combines rows with identical permission and decision bodies. Complete active integer families use a generated membership capability; partial groups preserve their exact members. Bool admission goes from 8 to 2 guards. All 34 source-specific checked native binding cases remain. |
| Boolean and null comparisons | 2 nominal lowering branches replaced by 1 prepared-result branch | 0 | Locally verified. Preparation records fixed outcomes independently of constant folding. Same-type boolean equality uses the normal word-predicate strategy. The null fixture observes both operand effects and their order for mixed identity, null/null identity and bool equality on both backends. |
| Void and never continuation | 2 nominal checks removed; 2 signature checks take their place | 0 | Locally verified. The bound call uses the lowered signature's existing `noreturn` fact. Function completion uses the same published direct signature. PHS contextual checks remain in preparation. Tests cover a cross-file terminator on both backends and catch/finally and incremental signature changes. |
| Integer constant evaluation | 0 | 0 | Reviewed and qualified. The existing evaluator already shares generated integer operator admission. It still needs its bounded operator subset and checked PHP-host evaluation. Paired tests compare compile-time and runtime results for all eight operations in the shared defined domain, and check compile-time rejection of overflow, zero divisors and unsupported shifts. |

## Constant and runtime boundaries

The shared domain covers integer addition, subtraction, multiplication,
truncating division, dividend-sign remainder, and bitwise and/or/xor.
Canonical integer literals and operator admission are already shared.
Declaration evaluation computes a required value on the PHP host and diagnoses
out-of-range intermediates, including signed minimum divided by or reduced
modulo minus one. Runtime arithmetic retains its native signed-overflow
limits and raises runtime errors for zero divisors. The constant evaluator
also rejects shifts in this bounded syntax even though runtime integers
admit them. Those differences require distinct execution and diagnostics.
There is no source-contract change in this cleanup.
