# R2-12 · Shared temporary owners, protected delivery and bounded snapshots

Doc Status: planning

[Audit](runtime_2_r212_audit.md) · [R2-11 reference](runtime_2_r211_results.md) · [Factory delivery](../../buffer_storage.md#runtime-2-collection-factory-delivery) · [Grouped tests](../../../runtime_2/factory_checks.py)

## Decisions and checkpoints

1. **Checkpoint one passed.** Intermediate compact collection owners have independent symbolic positions. Reuse the canonical application substitution, then pass the bound owner descriptor for construction, reading and cleanup. Index, method, literal, local, two-owner permutation and failure probes passed locally. A relay initially emitted an undefined descriptor. Binding the callee's requested owners before mapping its arguments fixed the settled case. An incomplete forwarding edge now declines sharing.
2. **Protected returns.** Use the existing completion reasons, finalizer frames and descriptor guards. Each protected frame starts with an empty private owner. An observable local contributes an independent copy. Transfer that acquisition to the pending frame and reset its source. Replay into the enclosing pending owner or the final output only after successful finalization. A failure during acquisition or replay leaves the caller's existing destination live.
3. **Checkpoint two passed.** Test nested finalizers, source clearing, appending, a forwarded return, a failed finalizer with final strong release and seven injected acquisition failures. Check wide snapshots at 24, 32 and 48 bytes and an aliased source. A follow-up mixed local and factory probe exposed an overcharged frame and led to explicit accounting for local, replacement and written input copies.
4. **Qualification.** Subtract fixed reservations from the 2,048-byte shared temporary budget and divide the rest among independent snapshots, rounded down to eight. Propagate the tightest bound through each forwarding edge. Verify actual descriptor geometry and the sum of reservation limits at emission. Only descriptor-sized places use a variable alloca, in the entry block. Fixed compact owner places retain 24 bytes. Two 1,008-byte copies and one fixed owner charge 2,040 bytes. Two 1,016-byte copies would charge 2,056 and use the typed path. This budget covers generic scratch, excluding unrelated machine frame costs, child activations and caller outputs.

## Verification

On dev002, compare isolated R2-11 at `eb1848ea7` with these changes using the [staging procedure](../../../runtime_2/README.md). Run `PHP=php8.5 python3 check.py verification --sanitize`. The final run passed 256 builds requested, 221 executions, 31 expected rejections, 150 distinct sanitizer executables, 186 program files and 379 object/archive paths. No application C++ input or runtime archive. AddressSanitizer instrumented the IR with leak detection enabled. UBSan linkage does not provide complete source instrumentation. Additional cross-file provider edit, deletion diagnostic and recovery produced three identical clean/recovered IR units. Local PHP lint and whitespace passed. The style check retains 18 pre-existing findings.

All eleven original probes passed again on dev002. Counting owned LLVM definitions before optimization across isolated programs, immediate and local consumers went from eight concrete generic bodies to zero, protected returns from four to zero and width probes from two to zero. Each producer or consumer has one shared body where used. Grouped counts include authored SDK methods. Visible copies are available_externally definitions.

| Fixture | Owned shared | Visible | Concrete |
|---|---:|---:|---:|
| Consumers and reordered owners | 8 | 2 | 0 |
| Bounds failure | 4 | 2 | 0 |
| Pending / failed finalizer | 4 / 3 | 3 / 2 | 0 / 0 |
| Nested finalizers | 8 | 4 | 0 |
| Final strong release | 2 | 1 | 0 |
| Protected rollback | 4 | 3 | 0 |
| 32 / 48-byte records | 3 / 5 | 2 / 2 | 0 / 0 |
| Inside / outside frame limit | 3 / 2 | 2 / 2 | 0 / 1 |

## Measurements

Dev002 CPU 11, Clang 18.1.3, direct IR at -O1, no debug, LTO or PCH. One build at a time, system linker, fresh caches then warm object reuse without linking. Use `python3 measure_vector.py factories --factories` in each installation. Additional loops sum the returned integer from wrap(x)[0] inside pick, element zero of a saved integer vector cleared in finally, or the third integer in a copied 48-byte record with an inline string. Each checksum was 4,999,950,000. Alternate revision order with one warm-up and 21 measured processes per revision, 100,000 iterations including process startup. Old → new medians in ns per iteration. Stack columns are Clang -fstack-usage for fn_measure alone. Application malloc calls counted separately by linker wrapping were identical.

| Loop | ns | Caller stack bytes | malloc | Executable bytes | Total IR bytes |
|---|---:|---:|---:|---:|---:|
| Immediate integer consumer | 13.35 → 40.99 | 24 → 72 | 100,000 | 16,712 → 16,976 | 42,743 → 39,134 |
| Protected integer return | 29.49 → 33.93 | 72 → 136 | 200,000 | 16,736 → 17,008 | 40,977 → 48,363 |
| Wide record | 100.58 → 118.94 | 328 → 392 | 100,000 | 27,312 → 27,200 | 99,614 → 100,327 |

Out-of-line pick, saved and wrap now report 72, 152 and 104 static bytes respectively plus a dynamic snapshot. Its requested size is eight bytes for these integers and 48 for the wide record, before machine stack alignment. These figures are per function. Do not sum them as a measured high-water mark. The optimized consumer still calls pick, which calls wrap. The optimized protected and wide callers have no remaining shared factory call. The wide caller includes one 48-byte alloca. A disposable IR experiment added alwaysinline at the pick call alone, the forwarded wrap call alone or both. Medians over 11 measured processes were 27.19, 39.42 and 12.54 ns, respectively. Both reduced the binary to 16,472 bytes in this one fixture. Review bounded visibility of the complete chain separately.

| Control | Fresh ns | Assignment ns | Fresh / assigned caller stack bytes |
|---|---:|---:|---:|
| Integer | 12.36 → 12.37 | 12.56 → 12.38 | 56 / 72 unchanged |
| Inline string | 45.45 → 45.86 | 44.56 → 43.95 | 200 / 216 → 232 |
| Heap string | 80.38 → 80.28 | 79.92 → 80.39 | 200 / 216 → 232 |
| Nested vector | 80.63 → 80.73 | 80.89 → 82.36 | 216 / 216 → 232 |

Each control retains three owned shared bodies and two visible copies, identical executable size and 49 more IR bytes. Integer fresh still has zero indirect calls, factory calls or scratch allocations in the optimized caller.

Across eight controls median cold wall time was 471.9 → 470.2 ms and warm 245.2 → 246.3 ms. Cold phase medians in ms were qualification 195.0 → 193.6, IR optimization and object generation 122.6 → 122.3, link and publication 27.8 → 27.6, native total 342.4 → 342.0. Peak RSS 88,576 → 88,320 KiB. No C++ frontend. Single observations per build. Small differences are inconclusive.

| Additional cold case (ms) | Qualification | IR objects | Link + publish | Native | Overall including first run |
|---|---:|---:|---:|---:|---:|
| Consumer | 191.4 → 191.5 | 62.7 → 70.1 | 27.5 → 28.1 | 282.5 → 290.6 | 421 → 426 |
| Protected | 191.1 → 194.0 | 58.3 → 80.9 | 27.8 → 28.3 | 278.2 → 304.0 | 409 → 435 |
| Wide | 189.6 → 198.6 | 165.3 → 170.7 | 28.1 → 29.8 | 383.9 → 400.1 | 523 → 547 |

## Remaining limits

- A relay declared before the callee that owns a hidden collection can still use a concrete outer implementation. The later consumer and producer share. Resolve owner demands independently of declaration order before widening forwarding.
- The budget reserves equal allowances for independent snapshots. Mixed widths can fall back conservatively. Unrelated whole-value fixed scratch still rejects unsupported wide assignments. A direct output or borrow alone needs no snapshot.
- Protected sharing covers compact collection results with handler-free finally. Generic scalar payload delivery across finally, general catches and suspension remain separate. The private descriptor convention, production default and inline policy are unchanged.
