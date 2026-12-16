# Result operations and copyable payloads

Doc Status: planning

[Carrier goal 4](carrier_preparation_plan.md#goal-4-publish-nested-results-with-copyable-payloads) · [Stage checklist](audit_checklist.md) · [Current result contract](../../carrier_slice.md#source-result-use)

Slices 1–5 implement [PHP result operations](../../error_values_and_take.md#php-result-operations)
for existing publications. Step 6 adds the PHP nullable integer result.
Nullable sentinel combinations in the table remain design examples.

## Equality decision

Use Option B for ordinary equality. **Admit the expression from its successful
types. Compare the active values of admitted expressions. Disjoint sentinel
and payload domains compare unequal.** A structured error exposes no value
and fails checked access, even if the other operand also failed.

1. Resolve the ordinary comparator on the exact success types, retaining
   nullable semantics. A plain operand supplies its own type. Reject an
   unsupported pair during preparation. A possible pair of boolean sentinels
   cannot rescue an unsupported pair of payloads.
2. Evaluate and snapshot the left operand once, checking structured success
   before reaching the right. Do the same for the right. A known mismatch
   still evaluates both reached operands. Retain the left value across RHS
   mutation and clean it up if the RHS throws.
3. Use the prepared payload comparator when both supply payloads. This includes
   ordinary nullable absence and numeric promotion for `==`. Two sentinels use
   ordinary boolean comparison, including across different result families.
   One sentinel and one nonboolean payload compare unequal. A boolean payload
   from a structured result or a plain boolean peer is an ordinary boolean
   value when the comparison is admitted.
4. For `===`, preserve ordinary scalar identity, including distinct numeric
   kinds. Negate the completed comparison for `!=` and `!==`. Never invert a
   failure or use truth conversion to determine equality.

| Reached values of admitted operands | `==` | `===` |
|---|---|---|
| Integer 0 and integer 0 | true | true |
| Integer 0 and float 0.0 | true | false |
| Integer 0 and false sentinel from two integer-result expressions | false | false |
| False sentinel and false sentinel | true | true |
| False sentinel and true sentinel | false | false |
| Two successful absent nullable integers | true | true |
| Successful absent nullable integer and false sentinel with the same nullable payload type | false | false |
| Structured error on either reached side | throw | throw |

**Plain peers.** With today's ordinary PHP-flavor scalar rules, an integer
payload admits `$r === false` and rejects `$r == false` because `int == bool`
is unsupported. Use `is_success($r)` to ask about payload availability.
Apply the same rules to variables, literals and reversed operands. This
removes the old boolean success shortcut. Two integer-result expressions
still admit `==` even when one produces a sentinel at runtime.

## Preparation and lowering

Keep the canonical success type on the result protocol. Query
`Resolved_Value` on that type after admission. Ordinary `result` errors
provide diagnostics only. Project the alternate states of `result_or_false`
and `result_or_bool` as constant false and ordinary bool respectively.
Reuse ordinary metadata for their operations and conversions. Keep the
source context restrictions on implicit access, including exact typed local
initialization plus checked nullable removal. An available explicit cast
does not authorize an implicit operator conversion.

| Strategy | Preparation | Lowering |
|---|---|---|
| Checked operands | Resolve one ordinary operation with per-side access and conversion | Complete each reached check before the next operand, then execute once |
| Common value | Prepare each reachable projection to the requested type, such as truth or explicit cast | Merge each operand locally and preserve logical short-circuiting |
| Equality | Select one ordinary comparator, the compatible domains and any boolean alternative | Compare active domains, then use the selected comparator or boolean equality |
| Lazy selection | Check branch compatibility and prepare reached value access | Evaluate the selected branch only. A structured error never selects the fallback |

Reuse representation tags where available. Never read an inactive payload.
Keep nullable presence inside the ordinary comparator. Do not box scalars,
build a general union, or generate handlers for pairs of protocol families.
If an operation needs unrelated execution types for different active pairs,
pause for review instead of silently constructing a dispatch matrix.

## Implementation order

| Step | Work and exit evidence | State |
|---|---|---|
| 1 | Inventory source migrations and update the normative contracts before code. Cover success guards, error comparisons, truth, null tests, casts, coalescing, output and RHS order. Preserve existing native ABI decisions separately. | Verified on existing publications |
| 2 | Introduce explicit payload availability, `is_success`, and migrate guards including `!isset($r)` before changing presence. Both sentinels lack payloads. Keep `take`, error identity and whole-result forwarding intact. | Verified on existing publications |
| 3 | Resolve alternative values through bool metadata. Reject overlapping bool and nullable-bool payloads in both sentinel families at source formation, including generic substitution. Retain structured boolean results. Review boxed domains separately. | Verified on existing publications |
| 4 | Migrate checked access, truth, explicit casts, presence and lazy selection on existing publications. Check the change from result-level fallback to payload coalescing. A sentinel can compare strictly with null as an ordinary bool, so `!== null` alone cannot prove success. | Verified on existing publications |
| 5 | Replace peer observation and family dispatch with the equality decision above. Exercise both branch and materialized bool consumers. Preserve ordinary nullable and plain scalar behavior. | Verified on existing publications |
| 6 | Publish `result<nullable<int>>` first. Verify error, successful null, zero and nonzero through creation, forwarding, repeated reads, typed locals, `take`, arithmetic, comparison and fallback. Extend to sentinel protocols and representative copyable payloads after parity. | PHP structured nullable integer verified. Other combinations deferred. |
| 7 | Remove superseded generator and lowering paths. Count handwritten and generated predicates separately and compare preparation visits, retained memory and emitted operations with the baseline. | Queued |

## Review checkpoint, 2026-12-16

- Migrate availability guards to `is_success`, including negated guards, JSON
  member and handle checks and falseable search results. Use `take` for recovery
  and to keep an existing destination unchanged on failure. Plain nullable
  `isset` and lazy coalescing retain their behavior. Existing whole-result
  output, diagnostic identity, forwarding and the native ABI remain separate.
- PHP casts select a boolean alternative from ordinary conversion metadata.
  Structured boolean payloads remain legal. Both sentinel protocols reject
  boolean payloads, including nullable spellings. Shared source formation
  applies the restriction across flavors. A generic declaration returning
  `result_or_false<T>` already fails publication for abstract `T`, including
  with an integer caller. It cannot exercise concrete substitution today.
  Recheck that boundary when abstract result signatures are published.
- The [prepared comparator](../../../compiler/03_parse/structures/expressions.php)
  records one projection per operand. The [generator](../../../tools/api_generator/php/render_compiler_carriers.php)
  resolves the ordinary payload comparator. Split words and native storage
  share the same projection choices. No result-family pair table was added.
  Native structured operands still have a guard before the next operand
  and may call a checked accessor again during comparison. Investigate this
  redundancy with the representation measurements in step 7.
- [Grouped tests](../../../compiler/tests/compiler_capabilities/README.md)
  exercise availability, truth, casts, reversed equality, disjoint domains,
  both inverses, and reached operand order. The successful trace is `LR`.
  Failure probes append only `L` before `carrier_no_value` for a failed left
  comparison, failed condition, a sentinel reaching a failing RHS and a null
  comparison. Incremental formation rejects an overlapping payload and
  recovers with emission identical to clean preparation.
- On dev002 the default suite passed 945/970 both before and after the
  migration. The same 25 tests failed in each run, including collection
  lowering, compiler style and generator parity. The final focused C++ and
  LLVM run passed 38/38 and the JSON-enabled subset passed 4/4. The grouped
  numeric payload test took 1.64 seconds in isolation. Rechecking compiler
  style found no additional diagnostics after normalizing line numbers.
- Unique consumption, new boxed semantics and general unions remain outside
  this checkpoint. Step 7 retains the branch counts and preparation and
  memory measurements.

## Nullable integer checkpoint

The [contract and state table](../../error_values_and_take.md#php-result-with-a-nullable-integer-payload)
cover one PHP publication. Both spellings and the int64 alias resolve to the
same result. Ordinary C++ and JS source formation remains unchanged. The two
backends compile the same PHP fixture.

| Stage | Evidence |
|---|---|
| Parsing and binding | Existing nullable shorthand, canonical payload identity and direct synchronous function, instance and static method returns. |
| Preparation | The result retains its exact success type. An admitted occurrence selects a checked read and delegates to nullable preparation. Explicit integer initialization additionally requires presence. Whole-result operations preserve diagnostic identity. |
| Lowering | The caller owns an aggregate containing success, the existing two-word nullable payload and an exception. Direct forwarding passes the caller's slot through. Neither backend requires a new arithmetic, equality or fallback implementation. |
| Emission | In the inspected provider, C++ embeds the nullable struct. LLVM uses `{ i64, %ir_nullable_int64, [2 x ptr] }`. Successful wrapping uses inline storage. The failure path can allocate a diagnostic. |
| Tests | [Grouped PHP tests](../../../compiler/tests/compiler_capabilities/nullable_results.phs) and [provider](../../../compiler/tests/compiler_capabilities/nullable_results_provider.phs) check the state table, signed endpoints, repeated reads, exact output, lazy RHS effects, finalization and a diagnostic destructor on normal and exceptional exits. The incremental test switches the return contract, deletes the provider, restores it and checks fresh emission. |

Review the cost of the new per-expression storage reference with the step 7
memory measurements. In the emitted LLVM for `wrap_age`, clearing the
diagnostic creates, assigns and drops an empty exception. A proven fresh
destination could avoid those calls. Preserve clearing on reused storage.
Asynchronous and reference returns, general generic signatures, other
nested publications and consuming unique payloads remain outside this pass.

### Verification on dev002, 2026-12-16

The default suite passed 946/971 compared with 945/970 before publication.
The sorted failure lists matched exactly. All 20 capability fixtures passed.
The new fixture ran in 1.84 seconds alone and verified both LLVM modules
with `opt-18` before linking. Its successful output was
`LLRLRFFFED!unknown||0|25`. Each backend also ran 12 failing invocations
with independently checked output before `carrier_no_value`. Four additional
JSON-enabled tests passed, including record results and boxed extraction.
The existing style failure showed no new diagnostics by file and message.
