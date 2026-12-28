# Authored Runtime 2 cooperative scheduler proof

Doc Status: planning

The experiment starts at `de5f7c07c597e7f513e530d0fedc316d8779ed8c`. It replays
the [same-thread word frames](runtime_2_cooperative_word_frames.md) using an
[ordinary authored scheduler](../../runtime_2/qualification/authored_scheduler/scheduler.phs).
The qualification-only publisher emits a single Runtime 2 archive. Its
ordinary-v2 functions own nonpositive timer readiness, ready and delay staging,
child and parent publication, frame-result consumption, and the drive loop.
It uses the target-checked `datetime.sleep_chunk`, which calls
`clock_nanosleep(CLOCK_MONOTONIC, 0, ...)` and restarts EINTR with the validated
remainder. The scheduler supplies relative requests bounded by one day, matching
the preview loop's chunking. It never needs a deadline or an absolute clock
sample for this direct-await contract.

The [transitional LLVM adapter](../../runtime_2/qualification/authored_scheduler/adapter.ll.in)
owns the stack activation, restores its previous same-thread TLS activation
across a nested synchronous wait, and forwards opaque frame tokens and fields
to the authored code. Its physical frame observation, resume and destroy
still use the previous qualification's LLVM coroutine intrinsics. C fixtures
only track effects, inject allocations or host outcomes, and supply one
synthetic token to the permanent-failure control. No scheduler logic is linked
from C. The TLS model is local exec for these Linux x86-64 executable tests.
The archive itself imports only `clock_nanosleep` and the private resume
adapter. The tested host binding resolves `clock_nanosleep@GLIBC_2.17`, and the
executables declare only libc as a dynamic dependency.

## Qualification

The original split-unit fixtures pass at application `-O1` and `-O2`. They
cover the protected result, finalizer timer, propagation of one owned
exception through its child and parent frames, root and child frame
allocation denial, and negative, zero and positive timer delays. Each
successful allocation is read and retired once on the driving thread.
The authored archive is published at `-O1`.

A separate witness executes a nested synchronous wait before its outer
function arms a second timer. Its output is `OIJMP2`, each of two drive entries
leaves, and two frames are consumed and retired. An injected EINTR returns a
one-millisecond remainder and the host shim issues exactly that retry. A
synthetic long timer yields requests of 86400 seconds and one millisecond,
then prints `SR17`. The unmodified ordinary launcher denies the private frame
grant. Emitted application manifests use independent LLVM units and declare no
native source, C++ helper, or scheduler archive by default.

## Permanent wait failure and frame retirement gate

A direct driver control starts an opaque token that arms a two-day timer.
The first one-day chunk succeeds synthetically and the next host request
returns EINVAL. Drive returns its private wait-failure outcome with the
original pending token, one remaining day, completion still zero, and no
second resume. The same test with `INT64_MAX` leaves
9223372036768375807 milliseconds after one completed chunk. The invalid transition and permanent wait error are separate
outcomes of the source state machine. This preserves the frame owner and
delay information for a retirement path.

The transitional adapter cannot retire an in-flight coroutine frame. Before
any installed managed qualification, replace its observe, resume and destroy
operations with generated producer-specific entries from common lowering and
LLVM 2. Inject a permanent failure while a child timer is pending under at
least one parent, and retire the active child then the waiting parents exactly
once. Verify live local cleanup, undelivered result and pending exception
retirement, the original caller destination, and restoration of the previous
activation. Repeat root-timer and nested synchronous wait controls. Until that
gate passes, the transitional adapter's exceptional drive edge is a
qualification tripwire and supplies no installed recovery behavior or public
diagnostic.

## Reproduce

From the repository root, stage Runtime 2, opt into `cooperative-word-v1` and
republish canonical text for that catalog. Pass the stage to the disposable
qualifier.

```sh
bash runtime_2/stage.sh "$stage"
php8.5 "$stage/compiler/metadata/publish.php" "$stage/compiler/generated" --profile=cooperative-word-v1
(cd "$stage" && php8.5 publish_text.php)
python3 -B runtime_2/qualification/authored_scheduler/check.py "$stage"
```
