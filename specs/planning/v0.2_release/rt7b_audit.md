# RT7B — Compiler-owned ownership lowering

Doc Status: planning

**Superseded by [RT-R0](rt_r0_audit.md).** Retain this inventory as evidence. RT-R2 assigns lifecycle policy to authored support.
Baseline [RT7A](rt7a_results.md), `87fa5d372`. The user selected option C. This proposal supersedes the authored count-function proposal. No production or normative changes in this audit.

## Decision and contract boundary

Keep ownership intents visible until the compiler knows their effects, representation and cleanup obligations. Expand the decisions once in common lowering. Both emitters render ordinary instructions and a small set of physical operations. Simple C++ remains the proposed owner of pool management, growth and recycling in RT7C. Native services retain physical allocation, matching disposal, descriptor invocation and platform unwinding.

Before implementation reconcile [runtime authority](../../authored_libraries.md#runtime-implementation-and-authority) and [ownership](../../ownership_slice.md#ownership-policy-and-optimization). The former currently assigns count transitions, weak locking and final release to authored code. Keep the [independent core](../../native_abi.md#native-core-dependency-direction), source permissions, ABI, count widths, allocator defaults, thread confinement and RT2B weak retention unchanged. No primitive is source-callable. Keep O8 allocation visibility separate.

## What exists

| Area | Reuse | Gap |
|---|---|---|
| [Owner intents](../../../compiler/05_backend/lowering/owners.php) | Allocate, empty, retain, observe, take, lock, checked borrow and construction completion. Writes distinguish initialization from replacement. | Cleanup and replacement releases are implicit. Preserve observe vs weak copy even when the current native helper is identical. |
| [Exact groups](../../../compiler/05_backend/lowering/exact_ownership.php) | Connected-slot proof, static layout, direct unique vs counted storage, separate rollback and completed hooks. | Unknown operations can disqualify an entire body. Never expand before certification. Preserve the existing conservative boundary. |
| [Scalar IR](../../../compiler/05_backend/lowering/scalar_ir.php#L691) and [control](../../../compiler/05_backend/lowering/control_ir.php) | Typed places, u32 loads and stores, word arithmetic, comparisons, labels, structured branches and calls. LLVM already zero-extends u32 and truncates stores. | Field projection expects a record layout. A handle slot, loaded control, payload borrow and callable lifecycle target are different operands. Add bounded physical projection and transfer support, with no pointer-as-integer transport. |
| [Cleanup](../../../compiler/05_backend/lowering/cleanup.php#L432) | Live guards, transfer exclusions, handler depth and unwind edges. | [C++](../../../compiler/05_backend/emit_cpp/function.php) uses scope guards. [LLVM](../../../compiler/05_backend/emit_llvm/cleanup.php) renders explicit drops. Both must invoke the same lowered release decision on every exit. |
| [Private bodies](../../../compiler/05_backend/lowering/private_readers.php) | Generated scalar functions already reuse instruction building, ordinary calls and cleanup planning. | Private nonthrowing lifecycle signatures, typed physical arguments, deterministic reuse across units, cache identity and prevention of recursive expansion need qualification. |
| [Exact header](../../../compiler/05_backend/native/exact_owner.hpp) | Two u32 words, aligned payload and static disposal evidence. RT7A uses a direct pointer and no counts. | C++ support and LLVM helper bodies currently make retain, lock and release decisions. |
| [General control](../../../tools/api_generator/templates/ownership/application_control.cpp.tpl) and [support](../../../compiler/05_backend/native/owner_support.hpp) | Immutable lifecycle table, checked casts, unpublished construction guard and matched disposal. | Native users also invoke these methods. Removing them globally would break the independent core. Never reinterpret one header as the other. |
| [LLVM visibility](../../../compiler/05_backend/emit_llvm/native/owners.imports.json) | Existing helpers, archive fallback and selective imports. | A migrated site must no longer request the helper implementing the same transition. Retain symbols needed by other sites. Check all profiles, SDK pins and invalidation. |

Additional consumers include [generated handles](../../../tools/api_generator/templates/ownership/application_handles.cpp.tpl), [sequence descriptors](../../../compiler/05_backend/native/sequence.hpp#L44), [weak identity](../../../compiler/05_backend/native/weak_hash.hpp), [errors](../../../compiler/05_backend/native/errors.hpp), [exception storage](../../../runtime/src/sequence/exception_impl.hpp), generator captures, global cleanup, structural readers and callback adapters. Some synthesized functions invoke cleanup planning independently of [ordinary function finalization](../../../compiler/05_backend/lowering/function.php#L356). Report these separately. A call-site census alone cannot prove native retirement.

## Focused evidence

Local PHP lowering and Clang -O2 on the main unit of each fixture. Count static calls and invokes to scpp_owner_* outside available_externally definitions before and after optimization. These are neither execution frequencies nor timings. Inlining can duplicate sites.

| Fixture | Emitted | Optimized | Selected observations |
|---|---:|---:|---|
| [RT2B](../../../compiler/tests/compiler_capabilities/rt2b/main.phs) | 226 | 65 | Exact shared drops 28 → 8, general shared drops 87 → 38. No direct lock or retain calls remained. |
| [RT7A](../../../compiler/tests/compiler_capabilities/rt7a/main.phs) | 49 | 10 | Direct unique drops 23 → 0. Direct allocation and ABI transport calls remain. |

In tiny_local the ordinary path already decrements strong, branches, decrements weak and deletes directly. Its remaining exact drop call is on the empty-access landing pad. No speedup is implied. Compare normal and exceptional paths separately. Reproduce with php compiler/tools/lowered_ir.php llvm FIXTURE OUT followed by clang -O2 -S -emit-llvm OUT/main.ll -o OUT/optimized.ll.

## Recommended decisions

1. Preserve existing high-level intents for future analysis. Settle exact representation before selecting physical steps. Build hot steps before cleanup planning where they need normal branch and failure handling. Attach a nonthrowing release target to cleanup obligations. Keep one cleanup planner.
2. Start with certified private exact shared, weak and direct unique groups. Dynamic, erased and external owners keep existing ABI transport. Track uncovered sites explicitly.
3. Reuse typed scalar places and branches. Add only the missing internal operations for handle capture, null, transfer, layout-qualified projection, checked access, invariant trap and physical hook invocation where existing operations cannot express them. Never expose a general pointer API.
4. Inline cheap presence, take, retain and lock decisions through ordinary lowering. Preserve overflow traps and checked empty-access exceptions as different failure modes. A failed lock returns empty. Presence of an expired weak handle differs from liveness.
5. Acquire once, clear moved sources, publish the incoming value before retiring the previous value. Preserve self-move, self-copy and failure atomicity. A borrowed projection carries no independent ownership.
6. Generate one reusable release body per compatible physical contract within the existing publication model. Pass disposal evidence as operands where practical. Do not duplicate per payload, source operation or exit edge. Allow the optimizer to inline hot portions. Keep C++ RAII and LLVM landing pads as transport.
7. On last strong release commit zero before calling destruction. Reload weak count after reentrant destruction, release the implicit hold and dispose only at zero. Direct unique release skips counts. Keep pending field rollback distinct from completed destruction.
8. Keep factory publication under existing guards. A zero strong count can also mean unpublished construction. Preserve caught recovery, ranked rollback and synchronous expiry. No weak pool, atomics or new synchronization in RT7B.
9. Keep allocation, physical projection requiring native layout knowledge, platform error reporting and descriptor invocation behind qualified primitives. Retire only policy helpers proven unused. Preserve independently built support and installed LLVM application independence.
10. Require one source of lifecycle decisions for migrated paths, no new per-type policy bodies, equivalent traces, and a measured comparison of compilation, code size and execution before widening coverage.

## Proposed stages

| Stage | Acceptance |
|---|---|
| B1. Contracts and inventory | Align authority contracts first. Record intent, physical representation, failure, cleanup, helper and boundary coverage. Add tests distinguishing expired, empty, unpublished and live. |
| B2. Hot operations | Use ordinary IR for exact moves, presence, checked borrows, counts and lock. Verify both emitters, overflow, evaluation order, no new ABI or duplicate count update. **Checkpoint 1**. |
| B3. Release and replacement | Generate reusable nonthrowing release bodies. Connect replacement, normal exit, early return, failed construction and unwind. Test reentry and self-aliasing. **Checkpoint 2** before retiring helpers. |
| B4. Qualification and retirement | Check C++ and LLVM on dev002, installed SDK pairs, helpers and fallback profiles, clean/incremental parity, sanitizers, default tests, execution, allocation counts, IR, assembly, compile cost and code size. Count remaining native policy consumers by family. |

Stop for review if ordinary lowered functions cannot express the lifecycle boundary without a second instruction engine, altered public ABI or reverse core imports. Keep RT7C and RT7D separately gated.
