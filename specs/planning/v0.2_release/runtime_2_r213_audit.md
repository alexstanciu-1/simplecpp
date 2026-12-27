# R2-13 · Generic order independence and call-chain visibility

Doc Status: planning

Baseline `000b6b1a2`. [R2-12 measurements](runtime_2_r212_results.md) · [Factory contract](../../buffer_storage.md#runtime-2-collection-factory-delivery) · [Visibility](../../authored_libraries.md#optional-optimizer-visibility)

## Reproduction

Six focused local builds against the isolated R2-12 installation at -O1, using WRAP from [factory checks](../../../runtime_2/factory_checks.py). Call relay with integer 7 and string "ok" in the entry unit. For the direct control call pick instead. All printed 7ok. Count definitions across units before optimization, excluding available_externally copies. Two SDK implementations, append and at, are separate from the authored counts below.

```php
function pick<T>(T $x):T { return wrap<T>($x)[0]; }
function relay<T>(T $x):T { return pick<T>($x); }
```

| Entry unit declaration order | Other unit | Shared application definitions | Concrete bodies |
|---|---|---:|---:|
| wrap, pick, relay | — | 3 | 0 |
| relay, pick, wrap | — | 2 | 2 |
| pick, relay, wrap | — | 3 | 0 |
| relay | wrap, pick | 2 | 2 |
| wrap, pick | relay | 3 | 0 |
| pick, direct control | wrap | 2 | 0 |

## Findings

[Preparation](../../../compiler/04_analyze/prepare/prepare.php#L4885) observes a call's result from the signature. For hidden owners it also consults the callee summary, which is published after [body preparation](../../../compiler/04_analyze/prepare/prepare.php#L174). This explains why moving wrap alone is harmless. A relay prepared too early can lack both the owner substitution and its projected calling convention. [Graph closure](../../../compiler/04_analyze/prepare/shared_generics.php#L267) safely declines sharing on an incomplete edge. Removing that check risks an undefined descriptor. [Body binders](../../../compiler/04_analyze/prepare/record_projection.php#L484) and [forwarded calls](../../../compiler/05_backend/lowering/field_places.php#L217) must agree with the settled plan.

[Visibility selection](../../../compiler/04_analyze/prepare/shared_generics.php#L322) admits whole acyclic graphs of up to four definitions, with per-unit cost 64 plus a 32-point allowance for records. The direct control imports wrap, append and at. Adding relay makes five definitions. In the split shared relay case there was no visible relay copy in main. This is separate from the [LLVM 2 call annotation](../../../compiler/05_backend/emit_llvm_2/renderer.php#L267), which excludes forwarding and requires an initializer on the target. Even the direct four-body control has neither the pick nor the wrap call marked. Local projected snapshot limits live on record_projection, while the visibility heuristic counts plan snapshots. Treat actual scratch and repeated call sites as separate costs.

## Proposed stages

1. Keep local observations and ordered symbolic substitutions during ordinary preparation. Bind hidden demands after summaries settle. Reuse canonical substitution, stable declaration identities and generation-local plans. Finalize provider order from source positions, independently of graph discovery. Allow a plain caller to acquire a projected convention when justified. Avoid a second body traversal. Preserve existing rejection for incompatible recursive substitution.
2. Propagate owner demands, frame bounds and invalidation through the existing graph. Lower from the settled convention. Test reversed declarations, file and manifest order, methods, permutations, repeated equal concrete arguments, recursion and provider edit/removal/recovery. **Checkpoint one** requires identical sharing decisions with optimizer visibility off and on, deterministic clean/recovered output for each source arrangement and unchanged cleanup.
3. Reuse [unit publication](../../../compiler/05_backend/lowering/publication.php#L332) and [invalidation](../../../compiler/compiler/incremental_project.php#L96). Keep the four-body control. Compare admitting five under the same cost budget with selecting a smaller connected portion and retaining ordinary calls at its boundary. Distinguish exposure from forced inlining. Select only useful root and forwarded edges with visible definitions, accounting for shared callees, fan-out and stack. Avoid marking unrelated calls in the same unit. **Checkpoint two** compares optimized IR, assembly, text, stack and timings before adopting either change.
4. Verify the isolated Runtime 2 suite on dev002, including sanitizers, injected failures and incremental recovery. Repeat R2-12 paired controls and multi-unit chains with integer, managed, wide and nested arguments. Measure compilation phases, object reuse, allocations, definitions, visible copies and final code size. Keep the existing private descriptor ABI, production provider and optimization flags. Record residual fallbacks explicitly.
