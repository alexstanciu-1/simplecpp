# C9–C11 — Production string storage

Doc Status: planning

[Audit](string_c8d_followup_audit.md) · [Build and test commands](../../../runtime_next/string/README.md) · [Isolated measurements](string_c9_measurements.csv) · [Production measurements](string_c11_measurements.csv)

Reference `0da2bb112` (C8D). All sustained runs used dev002. The two comparisons below use different baselines. C9 compares versions of the isolated SDK. C11 compares the previous production owner with the integrated replacement.

## C9 — Fresh construction and support dependencies

The common inline buffer copy decodes the source once. It constructs the live prefix in fresh inline storage when it fits, including short heap-backed sources. It publishes only after success. Longer copies use the existing heap copy operation. Managed and over-aligned tests cover both counter widths and failure rollback.

The isolated LLVM archive separates seven required support entries from 25 optional entries. The production SDK still supplies ordinary buffer operations. The optimized native copy helper fell from 853 to 670 bytes. The LLVM qualification executable fell from 44,816 to 38,896 bytes while its archive grew from 100,566 to 108,402 bytes. The C++ executable stayed at 39,232 bytes and its archive went from 67,640 to 67,360 bytes.

| Isolated operation, ns | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Fresh copy, 23 bytes | 17.02 | 13.55 | 17.34 | 13.75 |
| Copy, observe and destroy, 22 bytes | 11.45 | 9.09 | 11.47 | 9.26 |

## C10 — Integration and compatibility

The default build prepares the authored StringStorage from declarations and layout facts before building the runtime archive. The generated public string uses one owner backed by `buffer<byte,23,64>`, with 22 inline payload bytes and a live terminator. The 24-byte size and 8-byte alignment survive. The tag and ownership representation changed. **Rebuild the runtime and consumers together** under the new `inline_terminated_bytes_v2` fingerprint.

C++ is the default provider. LLVM can emit the same private unit independently of application backend selection. Ten authored roles and ten native bridges implement the storage boundary. The isolated SDK covers all 22 required LLVM string names. Production checks public failures before private operations and isolates bootstrap helpers from ordinary buffer exceptions. C++ still supplies native lifetime and literal bridges, and some higher operations still construct temporary std::string values. The previous std::string owner is gone.

The build emits private files per build tree. Standalone runtime generation uses a checked-in C++ snapshot verified by publication tests. Packaging still assembles private includes and remaps LLVM support names. Keep these checks when changing dependencies.

## C11 — Production measurements

Clang 18, libc++, -O2, CPU 6. The same native C++ caller linked each production archive. Columns identify the storage provider. Consumer backend equivalence was tested separately. One warmup and nine timed runs in rotating order, with allocation counts collected separately. Medians in ns per operation.

| Operation | C8D | C++ | LLVM | Allocations old → new |
|---|---:|---:|---:|---:|
| Construct 22 | 6.52 | 7.84 | 7.76 | 0 → 0 |
| Copy 22 | 6.50 | 9.41 | 8.83 | 0 → 0 |
| Assign 22 | 10.13 | 16.42 | 15.68 | 0 → 0 |
| Append from 22 to 23 | 37.39 | 28.80 | 30.76 | 2 → 1 |
| Construct 23 | 25.07 | 17.64 | 17.41 | 2 → 1 |
| Join to 23 | 40.19 | 21.43 | 20.66 | 2 → 1 |
| Copy 23 | 24.49 | 19.56 | 19.35 | 2 → 1 |
| Construct 4,096 | 65.41 | 61.35 | 64.71 | 2 → 1 |
| Copy 4,096 including observation and destruction | 72.58 | 76.29 | 76.93 | 2 → 1 |
| Append one byte after constructing 4,096 | 70.10 | 146.27 | 144.85 | 2 → 2 |
| Scan 4,096 | 525.13 | 525.22 | 527.60 | 0 → 0 |
| Fresh 4,096, batch of 128 live copies | 109.07 | 1,103.16 | 1,096.34 | 2 → 1 |
| Destroy 4,096, same batch | 37.34 | 194.61 | 194.94 | 0 → 0 |

The batch workload is sensitive to allocator trimming. In a single diagnostic repeat on the final binaries, whole-process minor faults were 350 / 29,449 / 29,450. With diagnostic `MALLOC_TRIM_THRESHOLD_=4194304` they were 348 / 348 / 349 and fresh copies cost 111.54 / 100.80 / 91.89 ns. Append still cost 70.43 / 143.19 / 144.32 ns. The replacement grows an exact-fit allocation on the next append. The previous owner had spare capacity here. No allocator setting changed in production.

| Build measure | C8D | C++ | LLVM |
|---|---:|---:|---:|
| Runtime archive, bytes | 2,340,870 | 2,377,616 | 2,393,788 |
| Unstripped client, bytes | 986,040 | 1,003,624 | 1,011,544 |
| Client compile and link, ms | 1,000.67 | 1,018.52 | 1,016.00 |

Client times exclude runtime compilation. Separate generation into fresh directories with published declarations and layout facts took 128 ms for C++ and 130 ms for LLVM, excluding native compilation. Both measurements use the median of three after warmup.

## Verification and limits

- All four provider/consumer pairings passed. Coverage includes nullable strings, fields, vector and hash writes, aliases, exceptions, output helpers, literal delivery, relocation and pinned views. Native tests used ASan and UBSan, with ASan for emitted IR. The dev002 sanitizer environment disabled allocation/deallocation mismatch reporting.
- Clean builds of each provider passed. No-op rebuilds preserved archive timestamps. A valid edit rebuilt the archive, invalid syntax preserved the last good archive, and restoration reproduced the clean archive byte for byte. Installed qualifications covered relinking and stale packages.
- All 448 sanitized buffer combinations passed across 28 element families, four policies, two generic modes and two consumers. Compact, permutation, inline, range and managed range checks passed, including 76 incremental edits per backend. The extended native module build passed with the LLVM provider. External services were outside this test.
- Default CTest ran 986 tests in 105.07 s after the assignment correction. 979 passed in the full run. Three passed after removing the dev002 libc++ include override for native qualification and list/keyed initialization tests. Four failures reproduced on C8D, namely compiler_style, generator_parity, runtime_family_contract and scalar_contract. The native frontend example also fails separately on both revisions on result use. The full build and suite therefore remain non-green.
- Independent C8D and replacement generator captures agreed on 17 accepted / 37 rejected generator cases, 129 / 244 runtime cases and 19 / 537 scalar cases. Differences were confined to input and prepared hashes, generated runtime.cpp and the two public string header variants. Scalar inputs are digest-keyed, so scalar output hashes were compared as multisets. Frozen baselines also contain unrelated changes and were left intact.
- A focused regression reproduced heap retention when assigning a short lvalue to a long destination. Restoring the public copy-then-move operation constructs the replacement before release and restores inline storage. The grouped native test checks the resulting storage form at all eight lengths. Both providers passed the repeat surface and sanitizer checks.

## Follow-ups

1. Measure spare capacity for append and allocator behavior under batches independently. Include short and empty copies, and keep the single-allocation benefit for heap construction.
2. Resolve the existing frozen fixture drift separately, then refresh approved provider outputs. Keep the snapshot reproducibility check.
3. Review remaining native temporary strings and bootstrap packaging. Compare against direct std::string in a separate benchmark after the storage work.
