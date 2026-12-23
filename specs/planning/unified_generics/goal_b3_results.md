# B3 — authored byte string with a live terminator

Doc Status: planning

[Audit](goal_b3_audit.md) · [Authored implementation](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/byte_text/ops.phs) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md#goal-b3--isolated-bytetext-pilot) · [Build measurements](goal_b3_build.csv) · [Workload measurements](goal_b3_workloads.csv)

## Scope and implementation

B3.1 uses an ordinary PHP-flavor struct with one private compact byte buffer. Both emitted records are 16 bytes, with no second length or stored descriptor. Zero live bytes means empty, including after clear. Clear retains capacity. A nonempty string has exactly one trailing live zero in addition to its payload. Payload bytes can themselves be zero. The first allocation has at least 16 slots. Growth doubles, clamps at UINT32_MAX and reserves at least the requested payload plus one. Maximum payload is 4,294,967,294 bytes. Tests reject larger requests before allocating. They do not attempt a maximum-size allocation.

B3.2 snapshots source length and validates offsets and headroom before growth. It removes the old terminator only after reserve succeeds. Self-append reads original live payload indices from the current owner after growth. It appends the new zero last. No stale slot address, raw pointer or published string conversion participates in this operation. The source is a const reference, so its count is read directly from the field. The compiler treats an ordinary record method receiver as writable. The prototype raises source exceptions for invalid operations. Exact published indexing diagnostics, native data pointers, pinning and view lifetimes are outside this pilot.

B3.3 compares the two emitters with the same scalar algorithm written in C++ and the current published string. No new intrinsic was added. B3.4 covers verification and measurements. Compiler, runtime, metadata, native ABI and production defaults are unchanged.

## dev002 measurements

Clang 18, libc++, O2 without LTO. Three independent rounds of five shuffled builds and 21 shuffled executions per arm, pinned to CPU 6 for execution. Tables and CSVs report medians of round medians. Source setup is outside the repeated workloads, including the allocation counters. Construction measures one full build and release. Each other call performs 64 passes on a prebuilt source, including the final release of the destination. Each pass checks length and last byte via the accumulated checksum. Scan also sums every byte. Correctness tests use nonuniform payloads separately.

| 4,096 payload bytes, ns per pass | Authored C++ | Authored LLVM | Handwritten scalar | Published |
|---|---:|---:|---:|---:|
| Push one byte at a time | 12,287 | 11,449 | 11,522 | 25,955 |
| Reserve then push | 10,932 | 10,290 | 10,307 | unavailable |
| Clear then append source | 4,791 | 4,522 | 4,811 | 90 |
| Assign from source | 535 | 538 | 534 | 81 |
| Assign then self-append | 6,636 | 6,374 | 6,619 | 200 |
| Scan | 5,454 | 1,819 | 915 | 921 |

Published push uses a reusable one-character string and the public append API. Published scan takes one checked view per pass. The prototype uses checked method calls. Published clear releases long storage whereas the other three arms reuse it. These are comparisons of available operations. The scalar control is the closer lowering comparison. The push result does not predict general string throughput.

At 4,096 bytes the authored and handwritten scalar implementations agree closely on range append, yet all take over 50 times the published time. Both emitted append loops still store individual bytes with live-range and capacity checks. C++ retains calls to the authored at method inside scan. LLVM inlines it and loads bytes directly. Neither matches the checked-view scan. Whole-owner copy already has a native memcpy path. Its gap also occurs in the handwritten buffer control and varies with size. At 16,384 bytes all four copies took roughly 2.1 microseconds. The cause of the 4,096-byte copy difference remains open.

## Allocation accounting

Separate binaries interpose ordinary C++ new and delete. Counts include requested bytes, excluding allocator overhead, and do not claim to measure every process allocation. All measured allocations balanced. Both authored arms and the scalar control agree on allocation counts.

| 4,096 bytes | Passes | Authored allocations | Published allocations |
|---|---:|---:|---:|
| Push | 1 | 10 | 9 |
| Reserved push | 1 | 1 | unavailable |
| Clear and append | 64 | 1 | 128 |
| Copy | 64 | 64 | 128 |
| Copy and self-append | 64 | 128 | 192 |
| Scan | 64 | 0 | 0 |

Empty construction allocates nothing. A one-byte push allocates 16 bytes in the prototype. At 22 bytes, repeated push takes two allocations totalling 48 bytes versus zero published. At 23 bytes both take two allocations. At 4,096 bytes growth requests 16,368 bytes cumulatively or 4,097 with reserve. Fewer allocations alone do not compensate for scalar range transfer.

## Build and verification

| Metric | Authored C++ | Authored LLVM | Handwritten | Published |
|---|---:|---:|---:|---:|
| PHP wall ms | 141.34 | 138.47 | — | — |
| Lower and emit ms | 9.17 | 8.96 | — | — |
| Native compile and link ms | 287.25 | 97.30 | 481.28 | 444.13 |
| PHP peak bytes | 24,877,696 | 25,043,448 | — | — |
| Optimized IR bytes | 68,209 | 40,164 | 38,123 | 13,966 |
| Stripped executable bytes | 642,104 | 661,712 | 639,816 | 637,976 |
| Repeat function static stack bytes | 88 | 72 | 88 | 120 |

PHP processes the complete fixture. Native timing compiles the operation unit and links the prebuilt driver and libraries. Control headers and emitted units contain different functionality. The published string implementation lives in a prebuilt archive. Sizes cover the linked benchmark, including its driver.

- Both emitters passed O0, O2, O3 and Os with the existing sanitizer harness. ASan instruments emitted LLVM. C++ also uses UBSan. All eight executions and both fault binaries passed again with allocation mismatch checks and leak detection enabled.
- Covered lengths 0 through 33 and 4,097, embedded zero, byte 255, self-append with growth, subranges with spare capacity, copies, moving a by-value parameter on return, invalid indices and ranges, truncation, reuse, and appending a byte read from the same owner across growth.
- Native failure injection tested the emitted push and self-append methods on a full owner. Allocation failure preserved address, capacity, count, every payload byte and terminator. Retrying succeeded. The driver also failed successive allocations through a repeated copy and self-append workload until it completed.
- Seven incremental/fresh comparisons per backend covered growth policy, field visibility, missing members and recovery. The existing permutation checks also passed eight edits per backend. No compiler production files changed. The full default suite was not rerun.

## Review before extending the compiler

Discuss a checked operation that copies an initialized range into spare slots for physically trivial elements. Prefer offset/count operands, snapshot the source limit, validate both ranges before mutation, use overlap-safe transfer and commit the count once. Review how to replace a trailing live slot while keeping failure atomic. A plain tail append after a separate truncate could expose a missing terminator if validation fails. Keep text termination, growth and alias policy authored. Separately investigate checked read visibility and the size-dependent copy gap. Preserve published short-string storage, native boundaries and indexing behavior until their own qualification.
