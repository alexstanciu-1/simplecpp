# Installed H03 suspension gaps

Doc Status: planning

Replayed the unchanged `generator_finally` and `async_delivery` sources
and verified their source and manifest digests against the H03 report
at `9e416df1ccaa953da9ae6f5bf868ed858bb80329`. Its compiler inputs match
`c8b76ce74`. Both fixtures fail before publishing an executable in
installed Wide Debug and Release. The Wide catalog is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.

## Generator frames

The first frozen denial is `generator_finally_cpp.cpp:1:1: Unavailable
runtime service: generator`. The C++ producer captures a string and
reads it in `finally`. PHP with the same shape fails too. PHP with
two word captures also fails. With a single integer capture, a
capture-dependent finalizer fails in both PHP and C++; moving the read
to the yielded expression and using a literal finalizer passes in both
flavors, printing `8C` on early exit. The original JS zero-capture
producer prints `9J`. The C++ zero-capture control also prints `8C`.

The target already publishes `scalar-generator`. The prepared
signature must fit the published family, and lowering checks the
concrete frame and finalizer operations next. The broader
`generator` requirement denotes an unqualified shape. The first
required capability is a frame that owns the managed capture and
provides its typed location to the finalizer across resume and early
retirement. A broader capability would also need explicit approval
for its admitted capture and cleanup shapes.

### Owned text capture

The joined compiler at `221b7843d` admits one by-value text capture for
the existing direct scalar cursor. Common lowering publishes its
24-byte text slot at offset 8 and a 32-byte frame. LLVM 2 acquires the
capture before activation and releases it after terminal cleanup.
The original C++-flavor `protected_cpp(string)` and matched PHP case
pass independently in installed Wide Debug and Release. The installed
[managed cursor qualifier](../../../runtime_2/qualification/managed_cursor/check.py)
also checks unopened retirement, cross-unit consuming move, named and
temporary early close, exhaustion and failed advance. A local allocation
observer counted one allocation and matching release for heap text.
Denying it preserved the caller's prior label and left no live tracked
allocation. The unchanged full fixture now reaches `nested(int,string)`
at `provider.phs:15`. Its multiple captures and persistent locals still
needed a typed frame and active cleanup qualification at this checkpoint.

### Nested captures and persistent locals

Joined `77b349957` adds [typed nested capture and local cleanup](runtime_2_nested_generator_frame.md).
Joined `3758e9182` separates the captured integer from the persistent local
in `local_cleanup(int)` and passes each typed address to its finalizer.
The original `generator_finally` sources now build on installed LLVM 2 in
Debug and Release. Default output matches the preview, and the original
byte-error mode prints `G` and reports `integer_cast_out_of_range` with
status 1. The separate abandonment control prints `TU` and exits with
Runtime 2's ordinary failure status. The native harness installs a
terminate handler for that control and observes status 86.

## Cooperative async delivery

The installation selects cooperative publication
`3646a83014d09add3bb0ef2ac51f0320f22f3f52cb20b6655f1b373a9dc125b2`
with archive
`4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
Withholding only the receipt in a private copy rejected a supported
word task with `Unavailable in runtime_2: cooperative-word-frames`.
Restoring the receipt recovered `8` in both modes. The stock Wide SDK
passed the C++ integer output, a PHP word and checked-text control
with by-value nullable integer input, and direct `unique<Ticket>` from
the original producer. Their outputs were `1`, `42:3:text`, and
`6D6` respectively.

The frozen `Unpublished async result: nullable<int64>` diagnostic
is a signature eligibility failure. Both C++ and PHP reductions fail
despite the active scheduler. The frozen manifest's JS and Python
producers report the same diagnostic. Reduced float, shared-owner,
and vector results also fail at signature preparation. The original
`result<unique<Ticket>>` additionally fails the synchronous-result
gate. Its wrapper needs delivery of the active alternative and
exactly-once retirement through a replacement exit before signature
admission can widen. Plain unique delivery already works. The full
fixture additionally reports unpublished inline and value-class
records, nullable records, checked nullable integer, integer
sentinels, weak owners, vector and hash results, and one unsupported
by-value hash parameter.

### Cooperative nullable integer delivery

Joined `a48f795ba` uses the existing 16-byte nullable integer layout in a
fresh typed caller staging slot. A producer writes that slot on its successful
terminal edge after any `finally` completes. The scheduler continues to
send the existing status and word fields. The caller only reads the staging
slot after successful completion. The
[installed delivery qualifier](../../../runtime_2/qualification/authored_scheduler/check_installed.py)
checks absent, present zero, negative, and replacement values through `await`
and `async_wait`, with real suspensions and two suspending `finally` blocks.
Injected wait failures at each suspension preserve the prior destination.
The original C++, JavaScript, and Python nullable-return helpers also ran
unchanged in a mixed-source caller. The full async fixture still requires the
other result and input families listed above. At `e6eb1f9ab`, cooperative
checked `result<?int>` still received a source diagnostic during preparation.
The legacy async profile retained its existing composed binding.

Joined `f1db3f537` also delivers `float`, `result_or_false<int>`, and
`result_or_bool<int>`. Floating point uses the existing 64-bit scheduler
word and preserves signed zero. Integer sentinels share the prepared
typed staging path with `?int`. The installed qualifier covers both waits,
real suspension, sentinel and payload states, and a suspending finalizer
that replaces a pending exit while preserving all prior destinations.

Joined `ed4e1aebf` delivers `result<?int>` through the existing 32-byte
checked carrier. Common lowering keeps the active success or error in a
typed frame slot and addresses its owned exception field during cancellation.
An ordinary failed result reaches the caller as a result. An exception
escaping `finally` cancels the pending delivery and preserves the prior
destination. The installed qualifier exercises both waits, replacement,
and cancellation after either the producer or relay owns a staged error.
The destructor trace checks exactly-once retirement at each edge.

Joined `30efc68ac` delivers direct `shared<T>` and `weak<T>` record handles
through the existing eight-byte owner layouts and typed staging. The
installed tests execute the original frozen owner producers and cover
named and moved returns, shared identity, empty handles, weak expiration,
and replacement or wait failure while a finalizer is suspended. The prior
destination survives and the allocation observer finishes with no live
blocks. Composed owner results and checked unique still need separate
qualification.

Joined `f85317a31` and `c5c3a410d` deliver the original inline record,
class-backed value, authored-destructor record, and nullable record shapes
through existing typed storage. Present nullable values use guarded cleanup.
Joined `ce2071836` gives empty destructor-bearing records the existing
one-byte addressable storage across await and preserves standalone destructor
behavior. The cross-unit checks cover both waits, suspended replacement and
wait failure, prior managed output, and exactly-once retirement.

Joined `905bb0a4f` delivers compact `vector<int>` and `vector<string>`.
The original producers run through both waits, and the fixture checks
independent mutation, discarded results, staged ownership and prior output
on failure. [Collection delivery evidence](runtime_2_h03_collection_delivery.md)

Joined `a2888372e` delivers all five frozen hash result shapes and admits
the frozen by-value `hash<int,int>` input. The existing compact providers
retain the caller copy and drop a canceled staged value. The focused run
checks insertion order, counted NUL bytes, and prior output preservation
with both waits and a suspending finalizer.
[Collection delivery evidence](runtime_2_h03_collection_delivery.md)

Joined `2da7fdaed` delivers private checked `result<unique<T>>` through its
existing 24-byte carrier. A successful alternative moves the unique handle
once. An ordinary failed result carries the owned exception to the caller.
A replacement exception or wait failure retires the undelivered active
alternative and preserves the prior destination. On resume, projections
into caller staging are rederived from the saved pointer. The checks cover
both wait forms and both carrier alternatives, including empty success and
single consumption.

At that revision all eight installed H03 observations matched the original
source oracles in Debug and Release. The unchanged `integer_control` and
`void_never` fixtures use exit-status assertions. The unchanged generator
and async sources execute their original checks. The replay labels the row
partial because it leaves host wait instrumentation and worker startup and
retirement to their independent qualifiers. The installed wait probe on
the same SDK matched real, interrupted, permanent and nested failure traces
and preserved the caller's prior text on cancellation. The fixed-batch
qualifier on stock Core at the same revision separately exercised publisher
activation, active and sleep waits, missing-archive recovery, and partial
startup retry with each thread joined once.
[Joined H03 replay](/tmp/scpp-r2-alpha-2da7.ou6lihz3/h03/report.json)

[Frozen support report](/tmp/scpp-r2-alpha-horizontal.Wu42ZP3b/replay/report.json) ·
[Exact source replay and receipt controls](/tmp/scpp-r2-h03-reductions.Zwtuhkvh/controls.jsonl) ·
[Focused reductions and build results](/tmp/scpp-r2-h03-reductions.Zwtuhkvh/probes.jsonl)

## Joined replay at ca3f76064

The relocated, attested Wide SDK matched all eight original build-mode
observations and ten executions. Debug and Release ran unchanged
`integer_control`, `void_never`, `generator_finally`, and `async_delivery`.
The original generator's bounds-error case retained its stdout and
diagnostic as specified by the oracle. Both generator executables
linked the installed Fields archive. Both async executables linked
Fields and the cooperative archive
`4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`.
The standalone programs required only libc at runtime.

The same Wide stage passed the instrumented wait qualifier in both
modes. The measured real suspension and interrupted wait match the
Preview outputs and remainder sequence. Permanent host failure uses
the installed checked wait error, retires the canceled frames, and
preserves the prior result in the standalone and nested text cases.
The H03 row still reports `partial` because its source replay omits
that separate host instrumentation and worker startup/retirement.

```sh
python3 -B runtime_2/qualification/support_replay.py "$WORK/h03" \
  --core "$CORE" --wide "$WIDE" --revision "$REVISION" --row H03
python3 -B runtime_2/qualification/authored_scheduler/check_wait_modes.py \
  "$PREVIEW" "$WIDE" --work "$WORK/wait"
```

[Original installed replay](/tmp/scpp-r2-h03-joined-replay.cUP3Hf2g/h03/report.json)
· [Measured wait cases](/tmp/scpp-r2-h03-joined-replay.cUP3Hf2g/wait.log)

## Optional exact-pin lifecycle evidence

Supply the built Preview tree and a previously recorded SHA-256 to add
the existing cooperative wait and threaded-worker lifecycle qualifiers
to the H03 source replay. The recorded Preview identity covers the
compiler and runtime trees, including generated public headers, and
`build/clang/libscpp_runtime.a`. It can be taken from a qualified
source export with a locally built archive. The wait qualifier also
requires the existing native test toolchain, including PHP 8.5 and
Clang 18 with libc++.

Use the same installed Wide profile for the source and lifecycle
routes. Stage it with the existing Wide, cooperative async and
threaded-worker installer options. The replay verifies the active
cooperative and default worker package receipts. The worker qualifier
copies the installation before removing sources, damaging its archive,
or restoring it. The wait qualifier uses the original SDK with
separate build output. The report retains the SDK attestation before
and after and verifies the actual linked archives for all five
lifecycle executables.

The wait observation covers Debug and Release. The worker lifecycle
observation retains the original Debug harness and covers active and
sleep waits, staged-grant preservation, a denied second worker start,
retry, reuse, and joining each thread once. The existing standalone
worker qualifier still tests stock denial and explicit activation.

The promotion replay runs the installed worker lifecycle in both Debug and
Release. Each mode records active and sleep waits, start denial and retry,
and the matching startup and join observations. It verifies that removing
the selected archive leaves the prior executable and LLVM manifest intact.
The cooperative timer and staged-text receipts retain the installed traces
and the Preview oracle traces. The support report binds these observations
to the executed LLVM products, selected archive digests and direct POSIX
imports. It also records the fixture, observer and helper inputs.

```sh
# Compute and record this once from the trusted Preview input.
PYTHONPATH=runtime_2/qualification python3 -B -c \
  'from pathlib import Path; import sys; from support_replay import h03_preview_info; print(h03_preview_info(Path(sys.argv[1]).resolve())["sha256"])' "$PREVIEW"

python3 -B runtime_2/qualification/support_replay.py "$WORK/h03" \
  --core "$CORE" --wide "$WIDE" --revision "$REVISION" --row H03 \
  --h03-preview "$PREVIEW" --h03-preview-sha256 "$PREVIEW_PIN"
```

With the selected lifecycle inputs, H03 passed the eight original
source observations and both lifecycle qualifiers on the exact staged
compiler from `5b8e081b895b257b41c8f88e8cf2b92396596c3f`. The two
selected archives were cooperative `4dd88109f44af6ab7689a844c77db8f90418111056c5750af7f98ea8d28eb806`
and worker `0f3e951db8c47e25a6eda71a988034970a4934137c81401a4451aa0639ab226f`.
The supplied Preview input pin was
`2a1fc57db8ff5deb155c1ffc8e467e9d4901caebee23c84ebcab97fe796b7dee`.
Without the optional Preview inputs the source-only report remains
partial. A wrong pin or missing worker selection keeps the original
source results and records unavailable lifecycle evidence before
starting either qualifier.

[Selected H03 replay](/tmp/scpp-r2-h03-lifecycle-route.oM7EU7X6/h03/report.json)
· [Wrong Preview pin](/tmp/scpp-r2-h03-lifecycle-route.oM7EU7X6/bad-preview/report.json)
· [Worker selection omitted](/tmp/scpp-r2-h03-lifecycle-route.oM7EU7X6/absent-worker/report.json)
