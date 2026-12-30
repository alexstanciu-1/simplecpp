# Runtime 2 root Exception fields and nominal catch order

Doc Status: planning

## First failure on `4a8a42ded`

| Witness | Runtime 2 result | Reference result |
| --- | --- | --- |
| Frozen [exception_field](../../../compiler/tests/fixtures/lowered_ir/exception_field/main.phs) | `storage:exception` at `r_Job.failure`. A separate source unit for `Job` reaches the same gate. | `empty:failed:retained:failed:cleared:copied` |
| Exact `Exception` and `?Exception` source return controls | Both deny `storage:exception` without any field. | The frozen field case exercises a propagated required return and a successful nullable return. |
| Frozen [exception hierarchy](../../../compiler/tests/exceptions_native.py) | `Unavailable runtime service: exceptions` at the `new Diagnostic` expression. Fieldless descendant throw and handler controls reach the same service gate. | `Finput.phs:11` |
| Cross-unit hierarchy edit | Editing only `DiagnosticBase` to extend `UnrelatedFailure` makes the earlier handler an ancestor and rejects the later `catch (Diagnostic)`. | The resident compiler preserves prior artifacts on rejection and restores the original output after rollback. |

A disposable metadata-only probe exposed further independent emitter boundaries. `Job.failure` has no emitted member storage. The nullable return has no `result` delivery. The always-throwing required return's caller takes a direct-value emission path and produces a duplicate SSA result. A broad storage service would reach these gaps without qualifying either operation.

## Root members and private synchronous returns first

Use the existing exact-root control for a prepared canonical `Exception` or `?Exception` member. The member requires exact owner-pointer storage, null initialization before any failing acquisition, and the same release operation on rollback, final destruction, and initialized inline copies. Keep the selected receiver alive while the right operand is evaluated. Retain the incoming reference before replacing or clearing the old value. Resolve the diagnostic accessor through the root control; a returned field value must keep its own hold after the record dies.

The unchanged frozen witness also needs an exact source-only `Exception` and `?Exception` return lane. The existing tagged fresh-output convention suffices: the caller passes a fresh owner slot, the callee publishes one retained pointer on success, and propagated failure leaves the output untouched. A successful empty nullable return has status zero and a null pointer. Prepare any required presence conversion before publication. A saved return owns its reference through finally, with release if a finalizer replaces it. Admission must cover the exact prepared member and exact synchronous result identity. General Exception parameters and archive exports require separate qualification.

The scratch LLVM probe reused the emitted root allocator, retain/release routines, and the ordinary coallocated record finalizer for a pointer member. It supplied the candidate member operations and return boundary as test IR, with the caller compiled separately. The probe passed initially empty storage, assignment, self-assignment, failed replacement with an unchanged old member, clearing, throwing a retained read, and a read surviving record destruction. Return cases covered empty and present success, a thrown root owner, and cancellation by either an existing guard or a replacement root error from finally. A controlled allocator measured three acquisitions per root with an inline origin and five with a heap-backed origin. Replacing a pending return with a second heap-backed error reached ten acquisitions. Across both configurations, 48 injected failures kept a valid prior member or untouched caller output and left zero outstanding allocations after cleanup. Both probes passed AddressSanitizer, UndefinedBehaviorSanitizer and leak detection. This qualifies the physical operations in scratch; both frozen Runtime 2 source fixtures remain at the boundaries above.

## Fieldless nominal hierarchy after that

Start with unrelated-first, ancestor-before-root and same-short-name cases across source units. The reference fieldless ancestor case prints `ExceptionF`. A reference case with `Alpha\Failure` and `Beta\Failure` imported under distinct aliases prints `parentF` for an `Alpha\Leaf` throw. The runtime evidence must use stable canonical declaration identity and prepared ancestry, preserving namespace and source ownership across compiled units. Source aliases resolve to the original identity. Preparation's per-run object identities suit compile-time shadow detection; the emitter needs a link-stable equivalent. An ancestry edit must invalidate the affected producer and catch sites.

Choose a private nominal descriptor carrier before implementation. Match the first prepared arm whose type accepts the dynamic identity. Root catches accept every qualified authored descendant. Owned intrinsic failures and allocation-independent diagnostics still bypass matching. The cleanup callback supplies disposal, while nominal evidence supplies identity. Keep the pending owner live while binding a separate handler hold, preserve it for bare rethrow even after rebinding, and route exceptional exits through the same finally cleanup. Only then extend the proof to the frozen field-backed descendant, its retained source snapshot, and weak observations.
