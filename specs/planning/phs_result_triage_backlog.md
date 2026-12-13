# PHS audit backlog for Result carriers

Doc Status: planning

This backlog groups the original audit triage rows T01–T09 that concern
`result<T>`, `result_or_false<T>` or `result_or_bool<T>`. It records the current
implementation evidence on `v0.2/develop-php`.

| Audit item | Scope | Status and evidence |
| --- | --- | --- |
| T02 · Boxed Result extraction and publication | Direct Result work. Covers implicit extraction and `take` from `result<mixed>` and `result<dynamic>`, plus authored `result_or_false<mixed>`. | Implemented in `b3ebd1783`, `5d302b40d` and `63c591b48`. The [boxed Result fixture](../../compiler/tests/fixtures/lowered_ir/boxed_result_extraction/main.phs) passed on C++ and LLVM with the JSON-enabled publication. The [falseable mixed fixture](../../compiler/tests/fixtures/lowered_ir/falseable_mixed/main.phs) passed in the default publication. |
| T01 · Absent-string concatenation | Shared carrier rule that also applies to string payloads of Result families. | Resolved in `9c29d31c4`. PHP `.` and `.=` require present string payloads. Sentinel states and structured failure raise `carrier_no_value`. A missing destination payload skips the right operand and the store. [Evaluation contract](../expression_evaluation.md#bounded-scalar-and-carrier-text-contexts--2026-10-20) · [Carrier write regression](../../compiler/tests/php_carrier_writes.php). |

## Inventory of direct PHS uses of `result<T>`

Scope is a structured Result used directly, with no preceding `take`. The
working model is that preparation knows the declared `T` and can admit checked
one-layer extraction at a payload use. Runtime decides whether that payload
exists. Each operation can instead preserve the wrapper or interpret its state.
The analogy with `mixed` is the deferred runtime check. A Result already has a
declared payload type, while a boxed value has a runtime kind. With
`result<mixed>`, the outer success check and the inner kind check are distinct.
The inventory records the baseline before implementing the goal. The
implementation table and evidence below record the verified behavior.

### Uses that read the payload

| Context | Example and current behavior |
| --- | --- |
| Typed by-value boundaries | `$n int = $r`, assignment to an existing `int`, `consume_int($r)` and `return $r` from an `int` function can extract from `result<int>`. Admission follows the payload conversion and the carrier's extraction policy. The scalar [implicit-conversion matrix](../../compiler/tests/php_carrier_implicit_matrix.php) compares initializer, assignment, argument and return with the corresponding plain payload. |
| Operators and casts | `$r + 1`, `$r < 10`, and `(bool)$r` use the payload in admitted numeric or cast domains. A stored failure fails the checked read. In an eager binary operation with checked extraction, a failed left read skips evaluation of the right operand. [Arithmetic and ordering](../expression_evaluation.md#uniform-one-layer-carrier-arithmetic--2026-10-27) · [Cast fixtures](../../compiler/tests/php_carrier_casts.php) |
| Text and updates | `$text . "!"` reads a string. `$text .= "!"` updates the stored string. Numeric operators such as `$r++` also have admitted wrapped destinations. A failed destination check prevents the update. [Evaluation contract](../expression_evaluation.md#bounded-scalar-and-carrier-text-contexts--2026-10-20) · [Write fixture](../../compiler/tests/php_carrier_writes.php) |
| Member access | `$r->field` and `$r->method()` look on the declared payload type when the specialization and member are admitted. Access checks success and borrows the selected payload, preserving its identity. [Member-access contract](../carrier_slice.md#php-take-outputs) |

### Uses that preserve the wrapper or interpret its state

| Context | Example and current behavior |
| --- | --- |
| Transport and selection | `$copy = $r`, a same-type parameter or return, and `return $pick ? $a : $b` in a `result<int>` function can preserve the selected wrapper, including a stored error. Returning `new Exception("failed")` from a declared PHP `result<T>` function constructs failure. The same expression in a local `result<int>` initializer was rejected. [Carrier transport](../../compiler/docs/carrier_values.md#implemented-boundary) · [Ternary contract](../conditional_expression_matrix.md#v02-full-ternary-selection) |
| Conditions and presence | `if ($r)` and condition-style logical operators treat a stored failure as false and test normal truthiness on success. `isset($r)` checks whether a payload exists, including successful zero, false, empty string and boxed null when published. `(bool)$r` is a checked cast and follows the payload path above. [Carrier condition behavior](../../compiler/docs/carrier_values.md#implemented-boundary) |
| Equality and identity | Equality operators use state-aware comparison for admitted operands. Comparison against a plain bool observes success, so `$r === true` can accept successful zero. A null-typed peer with `===` or `!==` tests for a present null payload when `T` can contain null. The `result<bool>` lowering defect below limits the plain-bool rule in practice. [Comparison contract](../expression_evaluation.md#state-preserving-carrier-comparisons--2026-10-27) |
| Constant dispatch | `match ($text) { "" => 0, default => 1 }` and `switch` dispatch admitted payload labels. A stored failure selects the default or skips a switch with no default. An exception raised while evaluating the subject propagates. [Match and switch contract](../match_v0_2.md) |
| Coalescing | `$a ?? $b` for two `result<string>` values selects a usable payload and produces a string. A present empty string skips the fallback. If both sides have no usable payload, the selection raises an error. This pairing also works for matching canonical int, float and bool. [Coalescing contract](../conditional_expression_matrix.md#v02-homogeneous-scalar-wrapper-coalescing--2026-10-20) |
| Output | `echo $r` formats a supported payload and writes the message of a stored error. Plain interpolation `"{$r}"` rejected a `result<string>` local. Interpolation of the evaluated payload expression `"{$r . "!"}"` ran successfully on a present string. `var_dump($r)` remains outside the published diagnostic surface. [Output contract](../output_v0_2.md) |

### Gaps and boundaries found by the initial probes

| Context | Current evidence |
| --- | --- |
| Source status and error methods | `$r->has_value()`, `has_error()`, `error()` and `value()` are unresolved on `result<int>`. `isset` covers presence. `take` exposes the actual exception for inspection or rethrow. |
| References | Passing `result<int>` to either `int&` or `const int&` failed the exact-storage check. Passing it to an exact `result<int>&` uses the wrapper's storage. Automatic payload borrowing would require its own lifetime and write rules. |
| Collection use and kind predicates | Indexing, `count` and `foreach` rejected a published `result<vector<string>>` parameter, while the corresponding `vector<string>` controls compiled. `is_int($r)` rejected `result<int>` while accepting `int`. These contexts do not currently apply the ordinary typed-boundary extraction rule. |
| Fallback and dispatch limits | `$r ?? 7`, `$r ??= 7` and cross-family wrapper pairs were rejected. There are no explicit error labels for constant dispatch. The false- and bool-sentinel families remain outside that dispatch slice, and a boolable true sentinel can pass `isset` without carrying a payload. |
| Lowering defects to track | `if ($r === true)` ran for `result<int>` and failed C++ lowering for `result<bool>`. A declared `result<int>` return using two packed arms worked with a full ternary, while same-type packed `match` arms and packed Elvis reached unsupported C++ lowering. These are observed backend gaps. |
| Publication | Only published and admitted payload specializations participate. General nesting and `result<Exception>` are outside the current surface. Automatic error propagation is deferred. [Carrier publication](../carrier_slice.md) · [Boxed Result scope](../boxed_results.md) |

The focused probes for this inventory used PHS on `v0.2/develop-php` at
`4421e4e94`, with default publication and the C++ backend. The scalar boundary
matrix and boxed and coalescing fixtures provide separate evidence for their
respective payloads and backends.

## Implementation goal and decisions

The goal covers structured `result<T>` in PHS. Existing supported behavior
needs focused verification. Source behavior changes require the owning
contract to record the agreed semantics.

| Requirement | Readiness | Scope and acceptance |
| --- | --- | --- |
| Typed assignment, arguments and returns | Verified | Checked extraction at admitted by-value boundaries, including scalar, string-vector, boxed and supported authored inline record values. Inferred locals and exact Result transport retain the wrapper. |
| Arithmetic, ordering, casts, concatenation and compounds | Verified | Admitted scalar payload operations retain the established evaluation rules. Checked left extraction can skip later operands. Failed compound assignment preserves its destination. |
| Fields and methods | Verified | Covered string-vector methods, native process/curl fields and authored inline data records. The source form and decoder bridge for `json_decode_as` are deferred for discussion after this goal. |
| Indexed reads and `count` | Verified for strings, string vectors and boxed payloads | Evaluate the Result once. A failed receiver skips the index expression. Retain a snapshot of the selected payload through index evaluation, including replacement of the source Result. Count applies to vectors and boxed collections. |
| By-value `foreach` | Verified for string vectors and boxed payloads | Retain the original payload for the loop even if the body replaces the Result. Preserve the underlying collection's ordinary traversal rules within that payload. |
| References and collection writes | Verified boundary | Keep exact storage binding. Indexed writes through the wrapper and by-reference traversal would need a separate mutation, aliasing and lifetime contract. |
| Conditions, logical operators and `isset` | Verified | Check failure, zero, false, empty string and successful boxed null under its publication. Preserve short-circuiting and distinguish condition truthiness from a checked bool cast. |
| Equality, identity and kind predicates | Verified | The plain-bool observation covers all four equality operators, both operand orders, success true/false and failure. Kind predicate admission remains as published. |
| Match and switch subjects | Verified | Dispatch on admitted payload labels and follow the existing default behavior for stored failure. Explicit error labels need a separate syntax and binding design if added. |
| Packed ternary, match and Elvis results | Verified | Keep the exact selected Result and evaluate only its arm. Elvis evaluates the left once and follows existing truthiness. |
| Plain fallback in `??` | Verified | A value-producing plain fallback requires exact `T` for structured Results with canonical int, float, bool or string. Preserve lazy evaluation and successful zero/false/empty. Keep existing homogeneous wrapper pairs and `??=` rules. |
| Echo and interpolation | Verified | Echo interprets the Result state. Simple and braced interpolation use the checked payload and ordinary formatting. A failed interpolation stops before output of its string operand. |
| Diagnostic output and direct error access | Design discussion | If included as new features, decide the `var_dump` representation and the source API for accessing the original exception. Those choices affect observable output, error lifetime and the behavior of querying a successful Result. |

Start with the existing-contract fixes and the bounded indexed-read/count
slice. Verify affected behavior through each relevant backend and use the
compiler's incremental edit, failure and recovery checks for changed slices.
Record any new semantics before implementing the corresponding design item.

### Current implementation evidence

- The scalar carrier call fixture verifies all four comparisons between
  `result<bool>` and plain bool on both backends. It checks successful true,
  successful false, stored failure, both operand orders and a right operand
  that replaces the left Result.
- The dispatch and scalar call fixtures verify packed match and Elvis on both
  backends. A selected Result carries its error or payload through the join.
  Elvis evaluates the left once and runs the fallback for zero or failure.
  The full-ternary control evaluates one producer and keeps a successful float
  zero or a stored failure according to the selected arm.
- The interpolation fixture verifies checked formatting of string, int, bool
  and float Results on both backends. A failed insertion emits none of its
  containing operand's bytes. With the JSON publication, `result<mixed>`
  formats a successful boxed false. A successful boxed null reports
  `boxed_scalar_kind`, while a stored failure reports `carrier_no_value`.
- The scalar carrier call fixture also verifies authored string-vector Result
  returns, checked `count` and indexed reads on both backends. The index sees
  the original vector snapshot if evaluation replaces its Result. Failed
  extraction skips the index, and a successful empty vector retains its bounds
  behavior.
- The same fixture verifies checked vector initialization, assignment,
  arguments and returns on both backends. A failed argument skips the callee,
  and the native boundary fixture checks that a failed assignment preserves
  the receiving vector. The string dispatch fixture verifies that a packed
  byte read retains the original text if its index replaces the Result.
- The same fixture now verifies string and float truthiness, float presence,
  bool and float Result-to-Result comparisons, and checked scalar extraction
  for initialization, assignment, arguments and returns. Its numeric update
  cases distinguish the original payload from a replacement made by the
  right operand. They check independent prefix and postfix snapshots and
  confirm that a failed destination skips the right operand on both backends.
- Published string-vector methods now use the runtime's const or writable
  pin. The fixture verifies that `has` and `remove` finish on the original
  vector when the argument replaces the Result, and that receiver failure
  skips the argument.
- The JSON-enabled fixture distinguishes successful boxed null, successful
  boxed false and stored failure through `isset`, strict null comparison
  and success comparison with a plain bool.
- The same fixture verifies checked bracket reads, indexed `isset` and
  `count` for published boxed Results. Missing keys retain ordinary boxed
  behavior, including the strict mixed-interpolation diagnostic. Replacing
  the Result in the key expression cannot replace the selected receiver.
- Both backends verify exact plain scalar fallbacks, including successful
  zero, false and empty string, skipped fallback calls, a once-evaluated
  fallback after failure and propagation of a reached throwing fallback.
  Preparation rejects implicit widening, cross-family wrapper pairs and plain
  fallback for `result_or_false<int>`.
- On both backends, by-value traversal of a wrapped string vector keeps the
  original elements after replacement. Successful empty vectors skip the
  body, failed Results stop before it and temporary sources evaluate once.
  An async probe kept the original vector across suspension. The JSON-enabled
  fixture verifies retained mixed copy-on-write and dynamic shared mutations
  after wrapper replacement. Preparation rejects a writable Result source.
- A resident compiler retained the consumer AST across a producer-body edit,
  a noniterable signature change, deletion and recovery. The successful
  states emitted the same C++ as fresh compilation.
- Optional process and curl publications exercise packed field reads against
  the extracted control and verify `carrier_no_value` for closed resources.
  The process field checks passed in a reduced fixture in both modes. The
  full process fixture's fragment-worker path requires a socket operation
  denied by the local sandbox.
- The authored inline record fixture uses a cross-file producer with an
  owned string field and an exception arm. Both backends agree on checked
  initialization, assignment, arguments and returns, direct field and method
  access, `take`, presence and packed selections. A failed receiver skips
  method arguments. Replacing a successful Result retires its live record
  once. A cleared Exception fails before a Result can store it. An
  incremental probe retained the caller across a producer edit, removal and
  recovery, matching fresh C++ emission in each successful state.
  [Inline record fixture](../../compiler/tests/fixtures/lowered_ir/record_result_fields/main.phs)

### Deferred source JSON decoder

The source type-marker form of `json_decode_as` will be discussed after the
Result goal. Both the packed field read and the explicit typed extraction
still stop during lowering at the source decoder path. Authored record
transport is independently verified. The native structural codec decodes
into an owned staging record. The source bridge needs to publish the record
or the original diagnostic once the full document has been checked.
The JSON contract also admits data classes with shared ownership.
[JSON record contract](../json_module.md) · [Native codec](../../compiler/05_backend/emit_cpp/record_decoder.php)

## Verification when revisiting T02

- Use the default publication for authored `result_or_false<mixed>`. Exercise a successful boxed false, a successful boxed null and `false_sentinel`, and verify that failed `take` preserves the receiving slot.
- Use the JSON-enabled publication for both structured boxed Results. Keep the existing checks for successful null and false, the stored `Exception` on failure, destination preservation, mixed copy-on-write and dynamic shared identity. [Boxed Result contract](../boxed_results.md)
- Use the [JSON fixture](../../compiler/tests/fixtures/lowered_ir/json_module/main.phs) and [regex fixture](../../compiler/tests/fixtures/lowered_ir/regex_module/main.phs) for module integration. Keep module-dependent reproduction results tied to their publications.

## Related audit evidence

- **T03** concerns default `Exception` storage and throwing an absent handle. The [exception contract](../exceptions_v0_2.md#construction-and-transport) supplies context for structured error transport. The T03 repair belongs to exception storage.
- **T08** concerns indexed callback dispatch and returning a shared record. The audit’s first-failure `result<int>` control is relevant regression evidence. It preserved a successful zero and the first exception’s subtype and identity through cleanup. Callback and shared-return follow-ups stay under T08.
