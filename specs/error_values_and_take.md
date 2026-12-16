# Carrier state and extraction

Doc Status: normative

Nullable absence and result failure are distinct states. A successful result containing an absent nullable payload remains a successful result. Presence, successful extraction and the truth of a contained value are separate questions. An admitted explicit scalar cast checks carrier state before converting the payload. A failed conversion cannot replace the destination.

The [carrier contract](carrier_slice.md) and [source carrier operations](../compiler/docs/carrier_values.md) describe the published surface. PHP `take` can extract the exact payload and, for a structured failure, its shared `Exception`.

## PHP result operations

These rules supersede earlier PHP result observations, fallback and equality
rules in the carrier, evaluation and conditional expression specifications.
They apply to authored results and existing publications. Check the outer
protocol before delegating an admitted operation to the exact success type.
A successful empty owner or absent nullable succeeds for both observation and
extraction. The [transfer rules](carrier_slice.md#authored-result-payloads-and-transfer)
govern repeated reads and explicit consumption.

- `is_success(r)` evaluates a result once and reports payload availability,
  exactly as single-output `take` would, without copying or consuming it.
  False, zero and empty text payloads succeed. Neither sentinel succeeds.
  Use this guard before inspecting a structured failure with `error()`.
- A structured error provides no implicit value. Checked operations fail on
  it. A false sentinel supplies constant false and a boolean sentinel supplies
  its boolean value when the ordinary operation admits it. This includes
  truth and explicit scalar casts. An explicit cast does not authorize an
  operator promotion. Preserve short-circuiting and all prior escaping and
  storage restrictions. Sentinel protocols reject bool and nullable bool
  payloads at source formation because their alternative domain overlaps.
- Resolve ordinary operations on the successful types first. Presence and
  coalescing require the ordinary payload capability. In particular neither
  a scalar result guard with `isset` nor fallback on a failed scalar result
  with `??` is available. Use `is_success` or `take` for recovery.
- Prepare equality on the successful types with ordinary scalar conversion
  and strict identity rules. Boolean peers do not observe success. For an
  admitted comparison, compare active booleans by value. Disjoint sentinel
  and nonboolean payload domains compare unequal. Strict comparison with
  null observes the active value. A boolean sentinel is distinct from null.
  A structured error fails even when both operands are errors. Negate the
  completed comparison for the inverse operators.
- Evaluate reached operands once in source order. Finish the left check
  before starting the right operand, retaining a snapshot across RHS effects.
  A disjoint comparison still evaluates both operands. A failed left check
  skips the RHS. Successful absence remains distinct from failure.

## PHP result with a nullable integer payload

`result<?int>` and `result<nullable<int>>` denote the same protocol.
At a construction boundary an exception produces failure, null produces
successful absence and an integer produces successful presence. A nullable
integer preserves its presence. Forwarding the same result preserves every
state and the original diagnostic. Inference preserves the whole result.

| Operation | Failure | Successful null | Successful zero | Successful 25 |
|---|---|---|---|---|
| `is_success($r)` or single-output `take` status | false | true | true | true |
| `isset($r)` or `$r !== null` | throw | false | true | true |
| `$r === null` | throw | true | false | false |
| Condition | throw | false | false | true |
| `$r ?? 10` | throw | 10 | 0 | 25 |
| `$r + 1` | throw | throw | 1 | 26 |
| `$r === 0` | throw | false | true | false |
| `$x ?int = $r` | throw | null | 0 | 25 |
| `$x int = $r` | throw | throw | 0 | 25 |

Evaluate each reached expression once. Check structured success before
applying the ordinary nullable operation, including its lazy fallback or
presence check. Failure skips later operands and fallbacks. Reads of this
copyable payload may repeat. `take` requires an exact nullable integer output.
Success assigns it even when absent. Failure preserves an existing output
and supplies the original error in the diagnostic form. Ordinary local-only
result restrictions continue to apply.
