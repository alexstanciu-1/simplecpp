# Runtime 2 failure propagation across managed lifetimes

Doc Status: planning

Audit after R2-1 at `a62267cb7`. Discussion proposal only.
[Bootstrap](runtime_2_r21_results.md) · [Failure boundaries](../../native_abi.md#failure-boundaries) · [Exceptions](../../exceptions_v0_2.md) · [Destruction](../../destructors_v0_2.md)

## Evidence from focused WSL probes

The isolated compiler staged from the commit built an integer caller printing 7 before calling divide(0). It printed 7, diagnosed division_by_zero and exited 1. Its object imported only write, dprintf and _Exit. These are direct C ABI calls generated from [target roles](../../../compiler/metadata/linux-x86_64.json). The emitter supplies the argument sequence, including the fixed LP64 format for dprintf. This private variadic call grants no general source-level variadic import permission. Output failure and short writes are currently unchecked.

Adding a Guard with an int field and an authored destructor exposed a compiler error before emission. [Layout collection](../../../compiler/05_backend/lowering/declarations.php#L840) eagerly requests the absent type_vector_int64 singleton. Remove optional-provider assumptions on the exercised path and require a source-located missing-service diagnostic for unsupported operations. Do not populate the scalar catalog with placeholder collection implementations.

With the full catalog, the lowered Guard caller had a shared cleanup on the call to divide and on checked exit. The divide body had no local guard. Adding finally redirected the call to the finalizer with an empty local release list. Rethrow then released the pending slot and outer owner. The reference bootstrap SDK rejected exceptions, so the finally observation is a lowering trace only.

A second probe used a Pair constructor assigning two shared Child fields with ids 1 and 2, then storing 8 / divisor. Each Child printed its id on destruction. Pair printed 9. The existing LLVM bootstrap SDK produced these observations. They are acceptance oracles for the new target.

| Path | stdout | stderr | Status |
|---|---|---|---:|
| Failure after first child, before second acquisition | 1 | division_by_zero | 1 |
| Failure after both children | 21 | division_by_zero | 1 |
| Successful construction and normal exit | 921 | empty | 0 |

Lowering registered the temporary owner before calling the constructor, armed the authored destructor after success and transferred the owner to the destination. The failing divide itself had no local release list. A future acquisition fault test should additionally inject failure inside the second acquisition.

## Reuse and gaps

| Layer | Reuse | Work |
|---|---|---|
| Preparation | Resolved handlers, completion, return conversions, transfer permissions | Preserve source rules. Runtime guards bypass typed catches and still run finally. |
| Lowering | [Cleanup planner](../../../compiler/05_backend/lowering/cleanup.php#L344), ordered actions, alternate edges, transfer exclusions and local handler depth | Preserve a failure successor even with no local actions. A missing cleanup wrapper does not prove a call cannot fail. |
| Construction | [Member guards and staged replacement](../../../compiler/05_backend/lowering/record_values.php#L116), destructor arming, private output publication | Qualify storage and release primitives independently. Roll back completed members only, and preserve genuine final ownership release. |
| Control | [Pending return and finally routing](../../../compiler/05_backend/lowering/handlers.php#L147) | Replace native pending storage and rethrow helpers. Save pending state separately while executing a finalizer. |
| Emission | [Reference cleanup blocks](../../../compiler/05_backend/emit_llvm/cleanup.php#L93) demonstrate call-site obligations and block sharing | Its personality, landing pads and pending capture assume a native exception runtime. [R2-1 guards](../../../compiler/05_backend/emit_llvm_2/renderer.php#L71) currently terminate inside any callee. |
| Libraries | Shared renderer, target identity, archive pins and service checks | Change the scalar package identity and invalidate callers and providers together. Old terminal archives are unsafe even with identical source signatures. |

## Decision for discussion

Prefer explicit propagation for synchronous authored calls. Use a hidden caller-owned failure slot, cleared on entry to a call sequence, and preserve the ordinary return transport. Initially give all ordinary authored calls the same convention. Leave native C signatures intact. A failed scalar return supplies a defined placeholder. Check the slot before consuming that value, publishing an output or executing the next effect. An indirect result remains unpublished on failure. Forbid a failure path from exposing a partial result. A normal result<T> failure remains a source value.

A static diagnostic identity suffices initially. Keep the error independent of dynamic strings, allocation and thread-local state. Define who owns transported bytes across library boundaries. Reserve a future distinct owned language-exception alternative without publishing its layout now. Move pending failure aside before finally. Cleanup and destructor calls need a clean independent failure context. Escaping destructor failure terminates under the existing contract. A new escaping finalizer failure replaces the saved exit. Report an unhandled failure only at process entry after cleanup.

An explicit status plus output pointer is also viable. It changes all scalar result delivery and makes every scalar call addressable at the ABI. Platform unwinding can preserve the ordinary successful call shape but requires a qualified unwinder, personality, payload and catch protocol. The C ABI alone provides none of these. No performance advantage is assumed.

## R2-2 checklist review

[Architecture contract](../../authored_libraries.md#runtime-2-architecture-checklist) · [Physical services](../../native_abi.md#runtime-2-physical-services). This is a proposed application of the agreed architecture. The ownership implementation choice does not settle the failure ABI. No R2-2 stage has started.

| Item | R2-2 acceptance or deferral |
|---|---|
| 1. C++ independence | Inspect actual object imports and final dependencies. Exclude C++ personalities, exception helpers, standard libraries and translated C++ IR. |
| 2. LLVM first | Run the isolated LLVM build directly. Compare observable traces with reference evidence separately. |
| 3. One pipeline | Use ordinary function and library lowering, Cleanup_Planner and prepared finalizer routes. No emitter-side lifetime analysis. |
| 4. Type constructors | Use the existing ownership obligations for the managed probe. Keep result values independent of propagation. Other constructors gain no new permissions. |
| 5. Layouts | Share the physical call description across declarations, calls and exports. Derive member paths and alignment from existing layout evidence. Reject missing evidence. |
| 6. Capabilities | Select release and rollback through lifetime capabilities. Preserve the final strong release of completed children. |
| 7. Combinations | No Pair, Guard, vector or payload-specific lowering rules. Probe a second field order and a different scalar payload. |
| 8. Authored algorithms | Keep diagnostics bounded. Defer general text formatting and collection algorithms. |
| 9. Storage | Prove fresh output publication, cleanup after partial acquisition and no access to inactive storage. Dense and sparse collection operations are deferred. |
| 10. External ABI | Qualify any allocator and matching release together. Keep foreign signatures unchanged. Define failure mapping including allocation failure and diagnostic I/O. |
| 11. Interfaces | Derive the new convention from the selected target for authored exports. Reject R2-1 terminal packages in both source and installed dependency graphs. |
| 12. Shared generics | Keep descriptor arguments distinct from failure transport. No new generic publication or specialization required. |
| 13. Cleanup | Test normal return, early return, checked failure, reverse release, constructor rollback, pending transfers, finalizer replacement and fatal destructor failure. |
| 14. Bootstrap | Stage without old runtimes, SDK, helper indexes or reference renderer. A missing optional type must never crash the PHP host. |
| 15. Incremental | Compare clean and incremental builds after provider edits, incompatible packages and recovery. Reject stale ABI identities and retain the prior executable. |
| 16. Optimization | Require correctness with checks present. Defer effect-based omission and inlining. Preserve the external ABI when optimizing locally. |
| 17. Diagnostics | Reproduce the absent vector singleton case first. Require an actionable diagnostic wherever storage or control flow remains unsupported. |
| 18. References | Keep the three recorded constructor traces as independent oracles. The finally trace is planning evidence only. |

## Proposed stages and checkpoints

1. **Target and call contract.** Address the reduced-catalog crash. Specify the hidden parameter, error identity, output validity, primitive failure behavior and package identity. Invalidate incompatible artifacts. Confirm the minimum allocation and disposal contract for stage 3 before committing to the managed gate.
2. **Scalar propagation.** Use a caller-owned slot across synchronous authored calls, including a guard-free intermediate function and a separately compiled provider. Initialize it once at the outer boundary. Ordinary callees require a clear slot and must never erase a pending failure. Check before consuming a return value, committing output or evaluating the next effect. Only the outer entry reports unhandled recoverable failures.

   **Checkpoint 1.** Verify success, first failure, suppressed later effects, a call with no local cleanup, source and installed ABI mismatch, provider edits and recovery. Inspect IR for premature termination. No managed provider is required here.
3. **Managed edges.** Qualify only the exact, thread-confined ownership and record operations necessary for the probes. Include matched allocation, acquisition, transfer, release, destructor arming and rollback. Reuse prepared cleanup actions on both normal and failing edges. A failure during acquisition must leave the previous destination intact. A destructor that lets a failure escape terminates under the existing nonthrowing contract.

   **Checkpoint 2.** Verify Guard and the Pair traces, actual second-acquisition failure, early returns, failed replacement, release counts and fatal destructor behavior. Confirm that an intermediate function with no guards still propagates into a caller with live guards. Stop for review if this needs a new ownership design or a C++ provider.
4. **Protected control flow and final verification.** Keep pending state separate while running cleanup and finally. Restore the original exit on normal completion, replace it on escaping finalizer failure and preserve it when an inner failure is handled locally. Verify nested finally, saved return cancellation and loop transfers within admitted scope. Run integrated checks, sanitizer probes, object inspection and clean equivalence on dev002. Keep implementation checks small and local until then.

Defer typed language exception objects and matching, general ownership providers, callbacks through foreign frames, suspension and worker transport. Do not silently drop a handler, map a runtime guard into a typed catch or treat an ordinary failed result as an exceptional exit.

## Decisions for discussion

- Use one hidden failure pointer for synchronous authored calls. Preserve existing explicit argument order and any required first-position indirect destination. Append the hidden pointer after ordinary physical parameters. Keep system entry, foreign functions and nonthrowing primitive signatures separate.
- Start with a zero success code and stable nonzero diagnostic codes from a shared target catalog. Publish the code mapping identity. Keep messages at the reporting boundary. No heap, thread-local error state or language string is needed.
- Allow only the minimum exact-owner operations needed for the real rollback tests. This is a dependency of the second checkpoint. Broader ownership layout and weak observation remain independent decisions.
- Preserve the original diagnostic and status on a diagnostic write failure. Treat ordinary output failure as a separate policy decision before changing observable behavior.

## R2-2 decision

The [return experiment](../benchmarks/runtime_2_returns/README.md) and subsequent review supersede the hidden slot proposal above. Use the [four-tag return convention](../../native_abi.md#runtime-2-synchronous-returns-r2-2) throughout stages 1–4. Checkpoint 1 covers direct transport and package compatibility. Checkpoint 2 adds managed rollback, indirect delivery and a physical owned-state probe. Defer general typed catches and exception construction.
