# R2-11 · Shared factory overhead

Doc Status: planning

Baseline [R2-10](runtime_2_r210_results.md) at `8344888a8`. Preserve the [delivery contract](../../buffer_storage.md#runtime-2-collection-factory-delivery), one implementation per shared definition and existing production defaults.

## Local diagnostic

Local Clang 18.1.3, x86-64, -O1, generated word-fresh fixture in [measure_vector.py](../../../runtime_2/measure_vector.py) with ten iterations. Inspect the application unit using -Rpass=inline and -Rpass-missed=inline. Link the collection unit unchanged. Every disposable IR variant printed 45. Costs are LLVM heuristics, not execution times.

| IR change in wrap | Cost | Ordinary threshold 225 |
|---|---:|---|
| Baseline | 460 | Miss |
| Fold owner width to 16 | 450 | Miss |
| Omit reset and retirement after final transfer | 430 | Miss |
| Both | 420 | Miss |
| Collapse eight arguments to four for this call | 480 | Miss |
| Pass stable integer input directly to append | 345 | Miss |
| Direct input plus width and final retirement changes | 255 | Miss |
| Same plus collapsed arguments | 275 | Miss |

With inlinehint the final two variants inlined at threshold 325. Baseline with the hint still missed. The collapsed example reused d0 for layout and stride, dresult for init and null for transfer. This substitution only describes this fixture. Equal pointer values at one call do not prove equivalence across substitutions. None of these edits is a shipping optimization.

## Recommended sequence

1. Carry proven compact owner geometry from [physical storage](../../../compiler/types/physical_storage.php) through lowering into [LLVM owner construction](../../../compiler/05_backend/emit_llvm_2/renderer.php). Keep runtime widths for unknown geometry. Retain the [fresh owner guard](../../../compiler/05_backend/lowering/field_places.php) on every failure edge. Elide retirement of a moved empty owner only with a proven no-op drop and no remaining observation. Preserve the empty state wherever observable.
2. Trace the snapshot from [element lowering](../../../compiler/05_backend/lowering/elements.php) to append. Reuse prepared read-only input evidence. Require stability through argument evaluation and potential receiver growth, no escape or mutation and no observable acquisition, release or change in failure order. Keep the actual append copy. Never infer triviality from the first substitution. Retain the snapshot when proof fails. Checkpoint one covers aliasing, repeated arguments, managed acquisition failure, cleanup and finally.
3. Test a bounded hint for small, eligible shared bodies with visible definitions. Keep exactly one out-of-line implementation. Compare no hint, selective hint and diagnostic forced inlining. Checkpoint two compares mixed and repeated callers, size and optimized code. Treat projection consolidation as conditional. [Prepared projections](../../../compiler/04_analyze/prepare/shared_generics.php) have independent roles. Any private argument mapping must agree across declarations, calls, forwarding and incremental invalidation in [LLVM signatures](../../../compiler/05_backend/emit_llvm_2/descriptors.php). Retain initializer qualification even if pointers coincide.
4. Verify the isolated Runtime 2 suite on dev002 with sanitizers, injected failures, incremental recovery and reordered binders. Repeat the R2-10 benchmark with integer, inline and heap strings, nested owners, append controls and multiple callers. Compare time, allocations, code size, compile cost and implementation counts. Keep only measured improvements.

Open decision — prioritize lifetime proof and optimizer visibility. Defer private signature changes unless independent evidence justifies them. No new public constraints, type-specific factory code or forced global flags.
