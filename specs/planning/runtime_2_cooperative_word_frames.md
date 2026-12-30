# Runtime 2 cooperative word delivery evidence

Doc Status: planning

The WSL replay pinned `6e40a8b386` and used the unchanged frozen
`release.managed_field_writes` and `sdk.frames` rows. The full native
catalog was used only for the reference. The Runtime 2 stage used its
ordinary published catalog and canonical text. The exact-pin native
builds confirmed the three existing managed-field outcomes and `ok` for
`sdk.frames`.

| Runtime 2 input | First diagnostic |
| --- | --- |
| Frozen `release.managed_field_writes` | `main.phs:8:7: Unpublished async result: string` |
| Frozen `sdk.frames` | `main.phs:1:7: Unpublished async result: int64` |
| The reduced prior word witness, with and without a timer | `main.phs:5:7: Unpublished async result: int64` |

A disposable stage with the generated async-frame flag enabled reached
`Unavailable in runtime_2: extended-signature (produce) in main.phs`.
Allowing that diagnostic gate to pass in the same disposable stage then
reached unsupported `wait_child` for the one-unit reducer and unsupported
`timer` for the two-unit reducer. These experiments executed no admitted
async application and changed no catalog or runtime source.

## Distinguishing actual suspension

A cross-unit native reducer passes int and bool values to `parent`.
The parent awaits a word-producing `child` with a positive timer, saves
the result across a second timer in its own finalizer, and drops a live
protected object before entering that finalizer. The child can throw before
delivery. The caller observes the result only after the parent finishes.

| Path | Native and synchronous-control stdout |
| --- | --- |
| Successful child and parent | `BApcdXfr|42` |
| Child failure | `BApcdXfrC[child]|7` |

The Runtime 2 synchronous control removed the async syntax and both timer
operations. It matched both traces, including destructor order and the
preserved destination on failure. The trace alone cannot verify suspension.

An instrumented build of the same native scheduler showed the parent queue
its child and return to the driver. On both positive timers the frame armed
the timer, returned to the driver, and was resumed after the driver's wait.
The child queued its parent at completion. Scheduler callbacks, waits and
all observed frame resumes used one OS thread. Both native runs used
progress through the actual coroutine suspension path. In a separate
explicit `async_wait` reducer, delays of -1, 0, and 1 ms all printed
`SR9`. Only the positive delay queued a timer and returned to the driver
before resuming.

## First Runtime 2 frame boundary

Common lowering already distinguishes the synchronous root
`wait.child.i64`, suspended `await.child.i64`, and `await.timer`.
An await of an async call at synchronous entry uses the blocking driver.
Inside the async producer, the same source form can park the frame.
Argument evaluation, result destinations, lexical cleanup and unwind
targets are explicit. In the reducer the parent await carries the live
protected owner on its failure edge. A successful child result is saved
with a finalizer return reason. A failure instead travels as the owned
pending exception. Both paths retire the protected owner before the
finalizer awaits its own timer.

The first useful implementation can use a direct int64 result and
owned scalar arguments. It needs a lazy root operation, a resumable child
operation, a positive timer that transfers control back to the same-thread
driver, and a terminal word or failure delivery. The first simple frames
need a continuation identity, the captures and words live after suspension,
a pending child and parent continuation when applicable, and terminal
result ownership. Explicit nonpositive timers should take the ready path.
A root wait may block the host in the driver. A timer that blocks inside
the producer cannot satisfy this witness.

The common representation supplies the operations and edge obligations.
It does not assign physical frame slots, assign resume identities, move
ownership into a scheduler, or retire a frame when the consumer takes its
terminal state. The existing native LLVM backend uses coroutine intrinsics
to spill locals and stores a native promise around its exception bridge.
Runtime 2's synchronous tagged word and failure result can express terminal
delivery and rollback, but it does not encode a suspended state. A resumed
call must follow the correct normal or unwind edge, and frame retirement
must follow result delivery exactly once. The protected reducer additionally
needs its pending reason, saved word or owned failure, and active local
cleanup to survive suspension. Managed result types and suspended collection
or reference layouts belong to later slices.

The minimal acceptance trace should include the driver's observed control
return to separate a true await from a synchronous substitute. Neither
the frame ABI nor incorporation of the legacy coroutine path is selected.

## Disposable LLVM 2 execution proof

A separate WSL stage executed the unchanged cross-unit protected word
reducer and the timer-ready reducer. The proof fed common LLVM 2 lowering
into a private coroutine adapter. Clang split the continuation and the
private C driver used those resume and destroy entries. Application calls
and terminal propagation used the existing LLVM 2 tagged word and
exception cleanup. This proof used an explicit test-only overlay on the
staged compiler and an explicit link of the driver, without a public
capability, provider publication or shipped ABI decision. The linked
protected proof depends only on libc.

The trace records entry and exit of each resume. Scheduling the child
returns to the driver before the child runs. Child completion schedules
the parent and returns to the driver before the parent runs. Both positive
timers arm and return before the driver enters its wait. Every driver,
resume, scheduling and ownership observation reports one OS thread.
The zero and negative delays produce no timer scheduling. The positive
delay produces one arm, driver wait and later resume.

| Protected reducer case | Result | Frame observations |
| --- | --- | --- |
| Success | Exit 0, `BApcdXfr|42` | Two frames acquired, read and retired once each |
| Child throws | Exit 0, `BApcdXfrC[child]|7` | Two frames acquired, read and retired once each |
| Root allocation fails | Exit 1, `BA`, `allocation_failed` | No frame created, read or retired |
| Child allocation fails | Exit 1, `BApXfr`, `allocation_failed` | Only the parent frame is acquired, read and retired |

The child throw returns one owned tagged exception. The parent's child
delivery checks its tag, transfers ownership into the existing pending
slot and retires the child's frame. The trace observes the same owner
again after the finalizer's timer, when the root delivers failure. The
ordinary caller catch retires that owner once. On success, the corresponding
frame retains the saved return word until the finalizer completes. The
caller then receives 42. The protected local destructor runs once before
the finalizer on success, source failure, and child allocation failure.

The witness uses the coroutine splitter to preserve the prepared captures,
saved return state, pending slot, and private child reference across a
resume. Its driver owns one runnable continuation and optional delay
at a time. Await transfers scheduling to the child. Reading a finished
frame consumes its tagged result before destroying it. An exceptional
frame allocation result enters the existing cleanup edge and publishes
no word. The proof checks normal terminal retirement for each admitted
case. It has no in-flight cancellation protocol, escaped task storage or
managed result carrier. Those paths require their own cleanup and
representation review.

## Qualification profile review

The separate `cooperative-word-v1` catalog permits the prepared `int64`
task binding and restricts async producers to private free functions with
by-value `int64` or `bool` inputs. The qualification runner alone grants the
frame service for a Runtime 2 application session. Its generated object
graph contains LLVM units. It links the private C driver and LLVM handle
wrappers directly, without a runtime module, installed archive or legacy
emitter. The ordinary launcher continues to deny the frame service. The
default catalog still reports an unpublished async result.

The proof's opaque handle is interpreted only by LLVM coroutine intrinsics.
Clang chooses the frame size and spills. The C driver sees a 32-byte,
align-8 promise with a parent continuation pointer at offset 0, terminal
int64 at offset 8, the existing owned failure tag at offset 16, and a
state word at offset 24. Static checks bind the C declaration to the private
LLVM type. Producer symbols and driver hooks have hidden linkage. Within the
proof, a null constructor result represents frame allocation failure, and
the caller uses the existing tagged failure edge. There is no library
export or external frame handle.

The driver runs a thread-local root loop with one runnable continuation
and an optional positive delay. The timer publishes it back to the driver
before the driver waits. The ready path bypasses suspension. Child
completion schedules its parent on the same thread. Reading a finished
frame consumes the tagged status and destroys the frame. The runner checks
one retirement per acquired frame and one retirement of the original
exception after transfer through the child's terminal, the suspended
parent finalizer, and the caller catch. It tests root and child allocation
faults and follows the ordinary exception distinction between a static
allocation failure and an owned exception.

Separate PHS units define the child, its awaiting parent, and the root
consumer. The runner verifies the actual cross-unit calls and the generated
resume points. Both `-O1` and `-O2` builds link only libc and exercise
successful delivery, a finalizer suspended with an owned failure, allocation
rollback, and negative, zero and positive timer delays. The proof leaves
in-flight cancellation deferred and leaves the public frame decision open.
