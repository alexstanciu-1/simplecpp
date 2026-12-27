# R2-5 managed dense element verification

Doc Status: planning

Baseline `4217ee8f0`. [Audit](runtime_2_r25_audit.md) · [Contract](../../buffer_storage.md#runtime-2-dense-managed-qualification) · [Test instructions](../../../runtime_2/README.md#r2-5-managed-dense-elements).

## Implementation and checkpoints

1. **Physical requirements.** Existing lowered slots supply stride and alignment. The standalone catalog publishes exact buffer-element permissions. Storage recursively requests the child service even for an unused signature or field. Checkpoint 1 passed locally with default and wide counters, heap and inline owners, missing text publication and unsupported integer storage.
2. **Lifetimes.** [Dense operations](../../../compiler/05_backend/emit_llvm_2/buffers.php) use checked counts and byte offsets. [Managed operations](../../../compiler/05_backend/emit_llvm_2/managed.php) share byte-owner copy with ordinary string delivery. Fresh construction initializes a slot, acquires its bytes and publishes on success. A replacement grows before touching contents. A whole-owner copy prepares an independent temporary. Relocation transfers inline ownership or the outer allocation. Checkpoint 2 passed locally including sanitizer runs, snapshots, fields, moves, replacement and injected copy failures.
3. **Atomic ranges.** Reused the reference strategy for direct fresh tails, staging the overwritten prefix and acquiring into a new allocation before relocating survivors. An aligned 64-byte scratch covers two string slots. Larger staging uses checked heap storage. LLVM uses explicit success edges and the existing failure word. No C++ exception machinery, dynamic descriptor calls, extra owner fields or separate generic compiler. The reference C++ rollback fixture independently reproduced three allocations with spare capacity and four with growth. R2-5 matched both counts. [Fault probes](../../../runtime_2/managed_checks.py) inspect the data address and allocation counter before the finally block reads any values, and check contents, capacity and live count through the source program.
4. **Packaging.** The library publishes buffer, range and canonical-text requirements. Source and installed clients check both success and propagation of an invalid index. Warm builds reused objects without linking. An edited library relinked and produced the same executable bytes as a clean build.

## Measurements on dev002

The final isolated suite completed in 75.11 seconds with 139 builds including 15 expected rejections, 120 execution checks and 164 inspected object or archive paths. All 96 application binaries depended only on libc.so.6. There were 76 distinct instrumented executable paths, several reused for fault injection. Clang rebuilt IR with address instrumentation and leak detection. UBSan flags on pre-existing IR do not provide full source-level UBSan coverage. The final run included heap scratch failure and partial acquisition rollback as well as both inline overlap cases.

The isolated R2 installation excluded the reference renderer, generated production catalog and unrelated working edits. The separate reference used the local RT-R3.2 bootstrap changes, including the string-element binding, compiled with the default CMake preset and bootstrap-only option. The reference toolchain used a temporary private libc++ 18 installation. No reference library was linked into R2.

The [driver](../../../runtime_2/measure_managed.py) used CPU 11 and LLVM output at -O1 on both sides. Each iteration constructs three string slots, performs overlapping self-copy to index one, reads the last element, adds its length and resets the buffer. Each process runs 100,000 iterations. Times include process startup and output. Nine samples per binary after one warm-up, alternating order. All checksums matched.

| Payload and minimum slots | Reference ns/iteration | R2 ns/iteration | Reference cold/warm ms | R2 cold/warm ms |
|---|---:|---:|---:|---:|
| 22 bytes, 4 | 125.21 | 73.70 | 382.5 / 247.8 | 495.1 / 246.9 |
| 23 bytes, 4 | 192.80 | 145.87 | 403.2 / 257.8 | 509.2 / 248.1 |
| 23 bytes, 8 | 197.49 | 145.76 | 385.6 / 248.9 | 498.8 / 241.1 |

Cold and warm builds are single observations excluding SDK publication. Executables occupied 26,656 bytes in R2 and 85,016 in the reference. For 23 bytes the R2 application IR occupied 28,562 bytes plus 47,446 for the private provider. The reference emitted 8,820 application bytes and linked precompiled support. This difference in work matters when comparing cold time. At -O1 the reference assembly calls scpp_inline64_append and scpp_inline64_range. The R2 application directly calls byte copy and staging routines, with separate authored append and size calls. This evidence is specific to these loops.

The four-policy empty-owner fixture emitted four owner projections sharing one set of three string lifetime helpers per unit. The overlap fixture adds one staging helper and one range operation for its owner policy. No runtime descriptor is embedded in an owner. Unused helper pruning, cross-unit reuse and cold compile cost remain optimization work.

## Boundaries

The first managed binding explicitly selects canonical string storage. The direct trivial leaves and append window remain byte-only. Extending the service list alone cannot qualify new elements. Other lifetimes need independent copy, relocation and retirement evidence. General generic forwarding, non-byte scalars, arbitrary records, erase, compact, repeated construction and sparse storage remain outside this goal. No production default changed.
