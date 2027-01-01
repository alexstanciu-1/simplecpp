# G13 storage observation inventory

Doc Status: planning

Static audit at `8d3c3ea6b`, before [G13–G19](v02_storage_effects_g13_g19.md).
The [evaluation contract](../expression_evaluation.md) governs execution.
Paths below start in `compiler/03_parse/structures/` or
`compiler/04_analyze/prepare/`. A failed proof can require retention or
rejection. It does not establish that the operation actually relocates storage.

## Production evidence and gaps

| Priority and owner | Evidence at baseline | Missing evidence or hazard |
|---|---|---|
| G13 · `abstract.php`, `storage_stability.php` | Expression, statement and root-write defaults report `unknown`. Literals succeed. Unsupported conversions report `unknown`. | Type, binding and shape guards can return false with no conflict. So can `value`, `payload` and a write without a protected target outside invocation. Record missing evidence as unknown and preserve a previously reported conflict. |
| G13 · `common.php`, `structs.php`, `expressions.php` | Names with origins, eligible field receivers and invocation `this` report reads. Plain assignments and updates report writes. Mutation expressions delegate to their statements. Inline payloads use the root receiver. | A known write can conflict with the protected binding. An absent origin, selected destination, branch or unsupported path lacks proof. Invocation permits specific receiver and formal writes. This permission cannot justify an arbitrary caller write. |
| G13 · `collections.php`, `functions.php`, `yield.php` | Append reports structural change. Yield and suspending await report suspension. Other await reports unknown. Stable indexed reads compose receiver, selector and bound probe/read conversions. | Missing stable-read or observer facts and possible expired-entry erasure fail without a reason. A checked bounds or missing-key failure alone leaves storage intact. An insertion can relocate it. |
| G13 · `common.php`, `collections.php`, `blocks.php`, `functions.php`, `structs.php` | No production emitter uses `replace`, `release`, `reenter` or `escape`. | Whole-owner assignment, reset, indexed stores, take, ownership transfer, arbitrary calls and captures can fall through to unknown or a failed guard. Require settled destination, retirement, dispatch or escape evidence before naming a specific hazard. A managed value alone proves none of these. |
| G14 · `expressions.php`, `match.php`, `blocks.php` | Numeric execution gates binary observation. Negation and ternary use scalar tests. Match requires exact result types. Blocks and if arms compose child proofs. | Truth-only and lazy operations can lack numeric execution. Follow prepared truth and branch conversions. Check every possible path without evaluating skipped code. Unary/cast conversions precede operand observation, match results precede labels and assignments can check the write before the RHS. First reported conflict follows proof traversal at baseline. |
| G15–16 · `functions.php`, `output.php`, `blocks.php`, `strings.php` | A scoped invocation body can publish `preserves_projection`. Return, unformatted echo and direct exception construction have bounded observers. Ordinary call expressions inherit unknown. | A scalar result says nothing about defaults, receiver, argument conversions, cleanup or nested calls. Formatter calls, interpolation and authored construction need separate evidence. Keep indirect and unresolved calls conservative. |
| G17–18 · `loops.php`, `iteration_observation.php`, `prepare.php` | Loop transfers succeed. `protect_field` checks key type and body, allowing the active element, key and independent plain locals. | Local collection availability and writable-element alias, capture and reference restrictions operate separately. A live element field write does not establish a safe subfield borrow. Check the entire invocation including later arguments and exits. |

## Consumer boundaries

* In `prepare.php`, later selectors, `require_inline_rhs`, shared field retention,
  indexed method receivers and projected arguments use interval proofs.
  Shared calls also require deferred body validation in `compiler/compiler/dependencies.php`.
  Earlier value arguments can precede selection. Defaults and later arguments
  must preserve the slot. Keep mode, provider, readonly and access checks.
* `stable_operand`, lexical-slot and simple compound tests guard unique
  borrows before binding. Keep them independent of settled operations.
  `simple_compound_rhs`, literal key checks and suspension counters also
  influence retention. Retaining a shared owner cannot stop element relocation.
* `stable_reads`, destructuring snapshots and the sparse-key and read-only
  iteration optimizations in `iteration_observation.php` need content, copy
  or synchronous-use guarantees. Address survival alone cannot replace them.

## Focused checks to retain or add

1. Exercise real producers with a fresh proof and inspect both success and
   conflict. Pair missing evidence with append, suspension and conflicting
   writes. Verify a later unknown cannot overwrite an earlier hazard.
2. Extend `compiler/tests/storage_effects.py` and `writable_inline_paths.py`
   with reached and skipped truth operands, checked traps, selector counters,
   shared aliases and independent writes. Compare stored and consumed results.
3. Use `writable_projection_loop.py`, `writable_projection_methods.py` and
   `storage_call_edits.py` for direct versus indirect calls, later invalidation,
   escape, throw and body edit, failure and repair against fresh preparation.
   Verify generated LLVM 2 IR with the staged Runtime 2 SDK.
