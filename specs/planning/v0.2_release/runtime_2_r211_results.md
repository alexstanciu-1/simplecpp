# R2-11 · Shared factory overhead

Doc Status: planning

[Audit](runtime_2_r211_audit.md) · [Baseline R2-10](runtime_2_r210_results.md) · [Delivery contract](../../buffer_storage.md#runtime-2-collection-factory-delivery)

## Decisions and checkpoints

1. Lowering carries the qualified compact owner's width from Physical_Storage. The terminal transfer uses record_transfer_out to exclude exactly the consumed guard. The owner is dead on this edge. Ordinary observable moves still restore an empty source. Unknown geometry retains descriptor loads. The empty constructor and failure guards remain.
2. **Checkpoint one passed.** Local integer, heap string, alias, pending return, failing finally and 12 injected failure checks preserved the old destination, independent copies and leak-free cleanup. A literal return exposed an invalid local-binding lookup during development and passed after correction. Dynamic tests on the descriptor's trivial bit increased Clang's estimated cost in disposable probes. Keep the semantic snapshot and use LLVM's existing escape and copy elimination at known descriptors. A managed acquisition can fail and must remain observable.
3. **Checkpoint two passed.** LLVM 2 reuses generic_visibility::inline on concrete calls to visible factories with the initializer projection. The existing policy selects acyclic chains within a per-unit budget. It permits record cost up to 12 under the normal policy. Only qualifying call sites receive alwaysinline. Forwarded calls and a six-append control remain unforced. No global flag, new binding convention or source permission. The integer caller now stores directly to the allocated block. Heap and nested inputs retain a managed scratch slot. Keep the distinct descriptor roles pending stronger evidence for changing the ABI.
4. **Dev002 passed.** Staged R2-10 at `8344888a8` and the isolated R2-11 changes, excluding unrelated edits. Run the [staging procedure](../../../runtime_2/README.md) with `check.py verification --sanitize`. 241 build requests, 206 runs, 31 expected rejections, 142 distinct sanitizer executables, 348 object/archive paths, 174 program files, libc-only dynamic dependency and no application C++ inputs. ASan and leak detection ran on instrumented IR. UBSan linkage does not provide complete source instrumentation for authored IR. Supplemental checks covered growth beyond the inline budget, recovery to the small body, deleting and restoring the provider in another source unit and identical clean/recovered IR. The final removal of three PHP grouping comments left executable tokens identical. PHP lint and whitespace passed. The style checker retained 18 pre-existing findings.

## Matched measurements

Dev002 CPU 11, Clang 18.1.3, -O1, direct LLVM, GNU ld, one build at a time, no debug, LTO, PCH or runtime archive. Run `python3 measure_vector.py factories --factories` in each published installation. The first sequential pass showed a noisy heap assignment baseline. All times below use the same paired rerun of the generated binaries. Alternate revision order, one warm-up and 21 measured processes per revision per workload, 100,000 factories and reads per process including startup. Medians in ns, old then new. Application malloc calls measured separately with linker wrapping, identical outputs and counts.

| Input | Fresh | Reassignment | malloc per 100k in either mode | Executable bytes fresh | Executable bytes assignment |
|---|---:|---:|---:|---:|---:|
| Integer | 41.39 → 12.10 | 42.02 → 12.34 | 100,000 | 16,992 → 16,568 | 16,992 → 16,568 |
| 22-byte string | 67.64 → 44.39 | 67.68 → 43.68 | 100,000 | 27,128 → 22,712 | 27,128 → 26,808 |
| 23-byte string | 100.86 → 78.41 | 103.14 → 79.68 | 500,001 | 27,128 → 22,712 | 27,128 → 26,808 |
| Three-element nested vector | 102.07 → 79.42 | 102.93 → 79.61 | 500,002 | 21,264 → 21,216 | 21,264 → 21,216 |

Reserved append/read controls had byte-identical optimized assembly across revisions. Integer 4.39 → 4.44, inline 36.22 → 36.32, heap 79.67 → 81.55 and nested 86.55 → 86.87 ns. Treat the variation as noise.

Cold build phases below are single wall-clock observations in ms. The Clang C++ frontend is absent. Objects include IR reading, optimization and code generation. Native totals include qualification, object work, linking, publication and orchestration. Each fixture starts with a fresh cache. Warm builds reused objects and skipped linking. Peak cold process RSS across all eight workloads was 88,320 → 88,576 KiB.

| Fresh | Qualification | Objects | Link + publish | Native | Overall | Warm overall |
|---|---:|---:|---:|---:|---:|---:|
| Integer | 198.0 → 193.6 | 73.2 → 62.7 | 27.6 → 27.9 | 299.8 → 285.1 | 430.8 → 413.9 | 249.4 → 244.4 |
| Inline | 194.4 → 189.4 | 156.9 → 151.2 | 27.6 → 27.7 | 379.8 → 369.4 | 512.0 → 499.3 | 247.5 → 246.5 |
| Heap | 196.6 → 188.3 | 160.4 → 148.5 | 29.0 → 27.4 | 386.9 → 365.1 | 517.1 → 493.2 | 250.5 → 242.9 |
| Nested | 197.6 → 190.5 | 89.2 → 92.4 | 29.2 → 28.8 | 316.9 → 312.6 | 452.2 → 442.6 | 246.7 → 251.1 |

## Optimized code and counts

The old integer caller called wrap. Its callee contained four indirect calls, two memcpy and two memset sites. The new optimized caller has no factory call, scratch alloca, memcpy, memset or indirect call. Only malloc/free call sites remain, including cold paths. The retained shared definition still has indirect operations. Fresh integer total emitted IR fell from 42,190 to 41,869 bytes while optimized caller text grew from 4,647 to 4,770 IR bytes. Heap caller IR grew from 18,384 to 25,402 bytes.

For a diagnostic comparison, relink R2-11 IR with the selected call attribute removed, with inlinehint on wrap, as shipped, or with alwaysinline on the entire wrap definition. Clang reported cost 420 against 225 normally and 325 with the hint. Medians over 11 rotated samples after warm-up follow in that order.

| Fresh | Normal | Hint | Selected calls | Forced definition |
|---|---:|---:|---:|---:|
| Integer | 27.85 | 27.94 | 12.26 | 12.26 |
| Heap | 93.36 | 93.02 | 80.43 | 79.43 |
| Nested | 88.86 | 89.80 | 79.39 | 79.23 |

Three callers shared one wrap and two authored vector operations. Linked text fell from 12,918 to 10,982 bytes versus the no-attribute diagnostic. The five-substitution test grew from 18,034 to 19,274 text bytes with identical file size. Nested fresh grew by 184 text bytes in the same comparison. Monitor repeated site expansion before broadening the policy.

| Fixture | Owned shared | Visible copies | Concrete generic bodies |
|---|---:|---:|---:|
| Five substitutions | 5 | 4 | 0 |
| Three callers | 3 | 2 | 0 |
| Record methods | 5 | 3 | 0 |
| Reordered binders | 4 | 2 | 0 |
| Three levels | 5 | 2 | 0 |
| Borrowed relay | 5 | 3 | 0 |
| Wide snapshot, pending finally, failing finally | 2 / 3 / 2 | 2 / 3 / 2 | 1 each |

Each benchmark retained three shared definitions, two visible copies and one wrap body. Inlining duplicates machine instructions at eligible calls without generating concrete declarations. The oversized snapshot, protected return and immediate indexing consumer gaps from R2-10 remain separate.
