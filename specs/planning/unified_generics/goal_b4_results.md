# B4 — checked range transfer

Doc Status: planning

[Contract](../../buffer_storage.md) · [Audit](goal_b4_audit.md) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b4--range-transfer) · [Builds](goal_b4_build.csv) · [Workloads](goal_b4_workloads.csv)

## Scope and evidence

1. B4.1 adds one exact-element readonly source borrow to a writable buffer operation. Preparation reuses reference binding and records peer field projections. Lowering selects owners and evaluates operands once. A test replaces the source through the final argument and checks the new contents and evaluation order.
2. B4.2 checks the live source, destination position and capacity before offset arithmetic. Both layouts share native transfer. LLVM emits checked memmove directly for compact, statically known trivial slots. Retained, managed and forwarded layouts use native support. The headers remain 16 bytes compact and 24 retained. No default, public generic constraint or existing ABI changed.
3. B4.3 copies directly into fresh slots with provider rollback. Overwriting managed slots stages the whole source before destroying the overwritten intersection and relocating. The 64-byte aligned lifetime test throws at each of four positions for fresh, replacing and overlapping transfers and checks live counts and final destruction. Retained tests include nested buffers of string-bearing records and shared class handles.
4. B4.4 replaces the ByteText append loop. A suffix includes its live terminator in the transfer. Interior ranges copy the payload and then construct one zero. The authored record still owns growth, headroom checks, empty representation and terminator policy. The production string is unchanged.

## dev002 verification

Both layouts and both emitters passed O0, O2, O3 and Os in the grouped range fixture, with four shared definitions (transfer, reorder, rotate and Pack.acquire) and zero concrete generic bodies per build. Three invalid borrow cases per backend and layout were rejected. Six incremental edits per pair matched fresh output or diagnostics, including failed edit recovery. ByteText passed seven edits per backend, four optimization levels and allocation failure checks. The native harness uses ASan for emitted LLVM and ASan/UBSan for C++ with the existing allocation mismatch setting. The retained, compact, private-header and descriptor permutation checks passed.

All 28 compact families passed both emitters under unified and forced concrete policies (112 executions). [Implementation counts](goal_b25_eligibility.csv) matched exactly. Across separate applications each backend emitted 218 shared and six concrete definitions. The three existing fallbacks each for entry and optional_text remain. The matrix now includes a range in the existing generic growth body and tests fresh, overlapping and cross-owner copies.

Default CTest had 975 of 982 passing in parallel. The two initialization ownership tests and native_qualification_cache passed separately without the toolchain include override. Four established failures remain in compiler_style, generator_parity, runtime_family_contract and scalar_contract. The 413 style findings matched the earlier normalized list.

## dev002 measurements

Medians across three rounds per version, five builds and 21 timed samples per arm per round. Clang 18, O2, separate caller, CPU 6 for execution. The baseline uses B3 fixtures on the same updated compiler and runtime. The published string has different storage and borrowing guarantees. The hand control follows the authored growth and bulk append policy.

| 4,096 bytes, ns/pass | B3 C++ | B4 C++ | B3 LLVM | B4 LLVM | Hand bulk | Published |
|---|---:|---:|---:|---:|---:|---:|
| Clear and append | 4870 | 1001 | 4587 | 995 | 999 | 90 |
| Copy then self-append | 6739 | 2059 | 6504 | 2046 | 2042 | 200 |
| Copy | 545 | 536 | 546 | 537 | 537 | 82 |
| Scan | 5572 | 6389 | 1890 | 1009 | 920 | 1063 |

Across 64 clear/append passes the buffered arms allocate once (4,097 requested bytes). Copy plus self-append still allocates 128 times. The published arm allocates 128 and 192 times respectively. At 64 bytes append takes 9.0/6.9 ns vs 6.8 hand and 34.8 published. At 16 KiB all three buffer arms take about 3.9 µs vs 193 ns published. C++ scan remains slow and was worse in this run. Scan was unchanged in source and the timing delta is not attributed to transfer.

| B3 → B4 | C++ | LLVM |
|---|---:|---:|
| Frontend wall ms | 141.43 → 142.39 | 143.08 → 143.38 |
| Lower and emit ms | 9.21 → 9.27 | 9.24 → 9.35 |
| Native compile and link ms | 296.14 → 289.93 | 101.36 → 100.80 |
| Optimized IR bytes | 68205 → 70176 | 40160 → 43595 |
| Stripped executable bytes | 642040 → 642200 | 662560 → 662832 |
| Append static stack bytes | 120 → 136 | 56 → 56 |

Both append implementations have two alternative memmove sites in optimized IR and assembly, one executed per nonempty append. Extracting the managed staging routine allowed Clang to eliminate the generic range call in the C++ byte path.

## Allocation spacing and growth

A separate link tracing 4,097-byte memmove observed destination minus source modulo 4,096 equal to 16 for all three bulk arms. In an independent disjoint memmove probe for that size, changing this offset from 16 to 32 reduced median time from 979 to 40 ns. Relinking the same timed objects with only a diagnostic allocator requesting 16 extra bytes for 4,097-byte allocations changed 4 KiB append from 1008 to 46 ns C++, 996 to 44 ns LLVM and 997 to 44 ns hand (21 samples each). This is machine and allocator dependent. No production padding rule follows from one distance or size.

Investigate growth and placement across sizes and allocators separately. A fused reserve and transfer could avoid moving overwritten slots or keeping an intermediate allocation alive. For self-append both copies must still exist in the final output. Explicit growth remains observable on later failure, including when a managed copy throws. Fusion needs proof of equivalent argument effects, capacity, failure order and source lifetime. This test mostly reuses capacity, so fusion alone would not resolve its spacing effect. Managed overwrite scratch, compact nested ownership, six existing transport fallbacks, raw spans and production string integration remain outside B4.
