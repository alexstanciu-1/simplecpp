# R2-14 proposal · Ordered hash foundations

Doc Status: planning

Baseline `9962fe7ca`. Follow the [architecture checklist](../../authored_libraries.md#runtime-2-architecture-checklist) and [key contract](../../authored_libraries.md#L430). No implementation or production switch in this audit.

## Focused WSL evidence

Staged Runtime 2 collections, direct LLVM at -O1, one independent source per check.

| Source shape | Result |
|---|---|
| `$h hash<int,string>; echo $h->size();` | Type does not accept arguments for hash |
| `function f<K>(K $key):K where K:HashKey{return $key;}` | Calling with int passed with one shared definition. String failed preparation with missing hash key policy. The identity body does not exercise hashing. |
| Generic record with two buffer fields and a method appending int and string | Without growth the call failed with buffer_full. Growing each to one first printed 7ok with one shared method. |

[Source attachment](../../../compiler/01_prepare_inputs/modules.php#L118) grants the installed vector source its identity and projection. Extend this registration to the installed map, keeping user inputs unprivileged. [Key eligibility](../../../compiler/04_analyze/prepare/generics.php#L828) already separates [semantic policy](../../../compiler/types/definition.php#L560) from native specialization. Qualify the canonical string policy independently of native hash pairs. Preserve exact byte equality, including embedded zeroes, and consistent hashing for equal keys.

The [reference algorithm](../../../runtime_next/src/collections/hash.phs) uses four dense buffers for keys, values, cached hashes and buckets. No sparse storage is needed. Retain the authored ordering, capacity, probing, duplicate rejection and rollback logic. Reuse [common lowering](../../../compiler/05_backend/lowering/expressions.php) and [dense operations](../../../compiler/05_backend/emit_llvm_2/buffers.php#L324). LLVM 2 still needs the HashKey operations and checked control group masks, bit extraction, byte update, first and remaining bits for 32/64-bit masks. Check zero inputs, high bits, shift bounds and short groups. Inspect failure propagation through the reference put method's finally before exposing writes.

## Proposed checkpoints

1. Publish eligible key policies, project hash and equality only where demanded and forward through reordered generic calls. Test equivalent keys, unequal colliding candidates, empty and heap strings, and integer widths.
2. Emit the existing trusted probe operations with direct LLVM and checked buffer access. **Checkpoint one** requires key and probe tests without a map, native linkage or additional public intrinsics.
3. Stage the authored dense provider. Verify reserve, insert, replacement, lookup, erase, reinsertion and reset through methods. **Checkpoint two** requires managed key and value failure injection, consistency after failure, release and insertion order.
4. Verify shared implementations across value and key combinations, nested vectors, clean and incremental provider edits, sanitizer runs and dependency inspection on dev002. Measure ordinary calls, code size and allocations. Keep full literal, indexed write-back, traversal and recursive whole-map qualification as the next surface review. Do not silently route unsupported operations to the reference provider.

## Separate optimization debt from R2-13

Track managed caller stack growth, residual indirect descriptor calls and wide chain compilation and binary size together against the [paired measurements](runtime_2_r213_results.md). No additional visibility tuning is required to begin key qualification.
