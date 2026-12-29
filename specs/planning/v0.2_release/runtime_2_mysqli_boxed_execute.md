# Runtime 2 direct mysqli execution with packed dynamic parameters

Doc Status: planning

The opt-in packed-history SDK publishes the existing General API
`db_execute(mysqli_stmt, string, dynamic): bool` through its mysqli archive.
The archive uses the canonical by-value dynamic input and holds one shared
owner through the call. The private projection borrows the ordered packed
rows and their text owners while Connector/C reads the bindings. It uses
the existing boxed scalar and counted-string projection from retained
parameters. This operation publishes no retained slots and does not
replace an existing retained binding.

The authored provider validates the receiver, packed shape and exact arity.
A scalar or non-packed table returns false with `expected packed argument list`
and preserves unread statement rows. The common execution path discards
prior rows on `bound argument count mismatch`, `invalid binding type`, or
`bound argument type mismatch`. Codes `i`, `d`, `s`, and `b` use the existing
Connector/C types. Any valid code accepts SQL NULL and present values must
match the exact kind. Zero arguments need no bind scratch. Normal execution
and error reporting reuse the existing statement owner.

Runtime 2 reserves its single Connector/C scratch allocation before
discarding rows. An allocation denial preserves unread rows and propagates
through the existing runtime guard, so a finalizer can observe the old
result and retry. The native parity runs cover ordinary outcomes. Native
allocation sequencing was outside this proof.

The [focused qualifier](../../../runtime_2/qualification/mysqli/boxed_retained/check.py)
accepts `--direct-native` and `--prior-direct` alongside the retained inputs.
It uses a disposable private Unix socket and compares the unchanged fixture
with the native preview and relocated installed Debug and Release. It
counts scratch releases on both ordinary parameter failures, injects a
scratch denial in each mode, checks zero-argument execution and General API
visibility, and verifies the preceding retained-mixed and typed selections
and warm recovery. A native Connector/C query supplies the actual SQL
NULL and binary byte observations.

The qualified publication is
`b36d982df7db47445d5ede5e2f2519054c445b94500135b0dfbcea03ab3b6bd9`,
with archive
`16b22612e89cc7ca783cf2792bf6bffad29be65a2553173b24cc7220178caab0`.
Each mode released all eight captures in the ordinary witness and sent
seven executions to Connector/C. The fault witness in each mode released
both acquired captures, preserved the prior unread SQL result, and retried.
The compatible prior retained publication
`936e7685b6604a0ebeb6c4d42073723c128027d8a8a75aee37393892177655e6`
still ran its mixed-slot witness and gated the new General operation.
