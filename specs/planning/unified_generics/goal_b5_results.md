# B5 — atomic growth and range transfer

Doc Status: planning

[Contract](../../buffer_storage.md) · [Audit](goal_b5_audit.md) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b5--atomic-growth-and-range-transfer) · [Builds](goal_b5_build.csv) · [Workloads](goal_b5_workloads.csv) · [Interleaved timings](goal_b5_paired.csv) · [Distance sweep](goal_b5_distance.csv) · [Managed transfers](goal_b5_managed.csv)

## Scope

B5.1 measured 1,600 combinations on dev002. The disjoint copy probe varies ten sizes, one or sixteen rotating pairs, four base alignments, ten displacements and both directions. Each row in the summary aggregates seven-sample medians. At 4,097 bytes and small positive destination minus source offsets modulo 4 KiB (8, 16 and 24, plus 16 from the reverse 4,080 case), memmove, memcpy and the 64-byte loop measured 1,050, 1,040 and 92 ns respectively. Elsewhere the medians were 62, 62 and 61 ns. At 2,048 bytes the block loop often lost. No padding or allocator change was adopted.

The Linux x86-64 heuristic selects disjoint transfers above 2,048 through 65,536 bytes at offsets 1–31 modulo 4,096. Thresholds interpolate between measured points. They are implementation choices, not a guarantee about other CPUs or libc versions. Same-owner in-place transfers retain memmove. A local noinline attribute preserves the block loop. After inlining into fresh allocation Clang had folded one loop back into a large memcpy. No global optimization flags changed.

B5.2 shares the compact single-slot staging code with managed range writes on both layouts. It stages only the overwritten prefix using up to 64 suitably aligned local bytes or aligned heap storage. New tail slots receive their final copies directly. Failure unwinds the failed provider call and then the successfully staged prefix. Full overwrite in existing capacity may still need full scratch.

B5.3 adds grow_and_copy_from through ordinary binding, descriptor propagation and the existing lowered range with an optional minimum. On growth it acquires the incoming range in fresh final storage while the old owner remains live, then relocates only surviving elements and commits. Separate growth is still observable on later failure. Both headers remain unchanged at 16 compact and 24 retained bytes. LLVM uses direct guards and memmove for small or same-owner trivial compact transfers with sufficient capacity. Large disjoint transfers share a native byte helper. Growth, managed, forwarded and retained operations use native support. The retained allocation and release paths currently use the same aligned operators as compact storage. Recheck pairing if either allocator changes.

B5.4 keeps growth policy and terminator handling in ByteText. The published string, vector, hash, generic constraints and compiler defaults are unchanged. No optimization recognizes a source method body or fuses independent statements.

## Verification on dev002

- C++ and LLVM passed the range fixture on retained and compact layouts at O0, O2, O3 and Os. Four shared definitions and zero concrete fallbacks per build. Six rejection cases and six incremental edits per layout/backend, including restoration after failed edits.
- ByteText passed both backends at all four levels, seven incremental edits each and allocation failure injection. Retained nested buffers, ownership handles, private headers and descriptor permutations passed.
- The [28-family eligibility matrix](goal_b25_eligibility.csv) matched without changes across 112 executions. Each backend still has 218 shared definitions and six unrelated concrete bodies across separate applications.
- The aligned managed sweep used 504 shapes (two source relationships, two capacity states, six destination positions and 21 source intervals). It checked 504 successes and 840 injected failures across all acquisition positions. Additional tests cover allocation failure, aliases, empty growth, preserving suffixes, maximum arithmetic and the live terminator. ASan covered emitted LLVM, ASan/UBSan covered C++ and the provider tests with the existing allocation mismatch setting.
- Default CTest passed 975/982 in parallel. The two initialization ownership tests and native_qualification_cache passed separately without the toolchain include override. The four established failures were compiler_style, generator_parity, runtime_family_contract and scalar_contract. The 413 normalized style findings matched the baseline.

## Managed costs

The native probe compares B4 separate growth and copying with B5 separate and atomic transfer. It counts calls on an eight-byte tracked provider. Timings use libc++ strings, with preparation and final scope cleanup outside the timed interval. They are independent of emitted ByteText timings.

For 1,024 incoming elements replacing one with capacity available, B4 used 8,192 heap scratch bytes and 1,024 moves. B5 used one local slot, no heap scratch and one move. For growth replacing all 1,024 elements, B4 requested 24,576 bytes across two allocations and performed 2,048 moves. B5 atomic requested 16,384 bytes once and performed zero moves. The old destination remains live until successful acquisition. Short-string full replacement with growth fell from 3,592 to 1,072 ns and 48-byte strings from 30,965 to 27,849 ns. The remaining element allocations matter for heap strings.

## Emitted code and performance

Clang 18, libc++, O2, separate caller, CPU 6 on dev002. Both versions use their own compiler, runtime and fixtures. The build and workload CSVs aggregate three rounds of five builds and 21 samples per arm. Because load varied between builds, the table below uses a separate interleaved comparison on the final executables, with one warmup followed by 21 randomized repetitions. Times in ns/pass for 4,096 payload bytes.

| Workload | B4 C++ | B5 C++ | B4 LLVM | B5 LLVM | B5 hand | Published |
|---|---:|---:|---:|---:|---:|---:|
| Clear and append | 997.7 | 59.8 | 984.2 | 57.6 | 57.6 | 89.4 |
| Copy | 535.1 | 66.5 | 533.8 | 67.0 | 66.1 | 81.4 |
| Copy then self-append | 2032.1 | 206.3 | 2026.6 | 206.3 | 202.7 | 199.1 |
| Push loop | 12264 | 10559 | 11369 | 10514 | 10555 | 25727 |
| Scan | 6354 | 5448 | 1007 | 933 | 1819 | 916 |

The published arm has different storage, borrowing and checked-view behavior. The repeated append benchmark grows only on its first pass, so the large improvement primarily measures transfer selection. Allocation counts for 64 passes are unchanged at one (4,097 bytes) for clear and append, 64 for copy and 128 for copy then self-append. Growth still needs the old and new storage simultaneously. For full managed overwrite with growth the tracked provider's peak destination and scratch footprint is 24,576 bytes in both versions, excluding the source. B4 releases the old allocation before staging, whereas B5 holds the old allocation during acquisition. Total new requests fall even when peak bytes do not.

| Metric | C++ B4 → B5 | LLVM B4 → B5 |
|---|---:|---:|
| Frontend wall ms | 140.84 → 140.47 | 144.05 → 143.00 |
| Lower and emit ms | 9.60 → 9.50 | 9.55 → 9.42 |
| Compile and link ms | 289.31 → 309.39 | 98.07 → 100.68 |
| Optimized IR bytes | 70,176 → 92,278 | 43,595 → 47,149 |
| Stripped executable bytes | 642,200 → 644,088 | 662,832 → 664,944 |
| Append static frame bytes | 136 → 136 | 56 → 40 |

The stack figure is the emitted append function's frame, excluding callees. Optimized C++ IR retains calls to buffer_blocks. Linked LLVM assembly shows vector loads and stores in that helper and a library tail copy. Direct LLVM has alternate call sites for growth, bulk bytes and memmove in the two authored terminator branches. No compiler-wide optimization settings changed.

## Remaining gaps

- At 64 bytes append rose from 8.98 to 11.25 ns C++ and 6.81 to 7.94 ns LLVM. At 16 KiB B5 took 234/232 ns versus 191 ns published. C++ scan still trails LLVM. Isolate small-range branching and C++ helper visibility before expanding the optimization.
- C++ optimized IR grew 31.5% and native compile/link time rose about 7%. Investigate keeping cold acquisition and relocation outside emitted units while preserving trivial fast paths. Compare full stack chains for managed calls.
- Machine-specific transfer thresholds need qualification on other CPUs. The tests cover the existing layouts and admitted physical providers. Spare-tail staging, changed allocator policy, whole-owner assignment reuse, new nested compact types and the six existing generic transport fallbacks remain separate topics.
