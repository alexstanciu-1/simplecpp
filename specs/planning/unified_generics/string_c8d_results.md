# C8D — Inline string SDK qualification

Doc Status: planning

[Integration audit](string_c8d_integration_audit.md) · [Measurements](string_c8d_measurements.csv) · [Reproduction](../../../runtime_next/string/README.md)

## Scope and evidence

The isolated provider uses a single 24-byte, 8-aligned `buffer<byte,23,64>` at offset zero, including the live zero for nonempty values. This fills the existing consumer reservation. Production is unchanged. The new SDK profile requires rebuilding earlier packages. Publication checks the prepared field policy and physical owner, including a negative test for 22 slots with the same overall size. The interface retains ten authored roles and ten native bridges.

At the D2 checkpoint both private storage objects linked with the bootstrap probe on dev002. Both injected growth failures passed and symbol checks excluded production string and exception construction. LLVM uses three i64 words, the existing wide inline operations and zero generated runtime call adapters for the private unit.

The C++ and LLVM providers each passed C++ and LLVM consumers, release and sanitizer runs, allocation rollback, embedded zeros, unsigned ordering, self-append, callback snapshots and independent copies. Native code used ASan and UBSan, emitted IR used ASan. The host set ASAN_OPTIONS=alloc_dealloc_mismatch=0. Installed-package checks covered relocation, pins, stale inputs, incremental relinking, header changes and clean equivalence. Recovery preserved the last valid publication after malformed bindings, an old profile, mismatched storage and a failed source update.

The first promotion from 22 payload bytes requested 46 slots. Truncating to three bytes and moving kept the same allocation. Truncating to zero retained capacity for reuse and clear released it. The failure harness intercepted requests for 4294967297 and INT64_MAX slots before allocation. These checks cover arithmetic and rollback, not successful allocations at either size.

## Measurements

Compared d2db9ae5f and the working SDK on dev002, CPU 6, Clang O2 with libc++. Same native client driver compiled with each generation's header and provider archive. One warm-up and nine timed runs per arm, rotating order, median ns per operation. Allocation counts came from separate binaries. Append and self-append include fresh construction. Scan reads an existing view obtained once per scan. Times include the public SDK calls. The LLVM provider also uses the native C++ bridges.

| Operation | Heap C++ | Inline C++ | Heap LLVM | Inline LLVM | Allocations before → after |
|---|---:|---:|---:|---:|---:|
| Construct 22 | 15.19 | 7.23 | 15.41 | 8.11 | 1 → 0 |
| Join to 22 | 18.14 | 9.48 | 18.34 | 10.13 | 1 → 0 |
| Append 21 → 22 | 34.08 | 12.12 | 34.47 | 13.21 | 2 → 0 |
| Append 22 → 23 | 34.13 | 29.35 | 34.47 | 29.22 | 2 → 1 |
| Copy 23 | 16.72 | 21.55 | 16.64 | 22.02 | 1 → 1 |
| Copy 4096 | 70.77 | 82.47 | 70.93 | 82.52 | 1 → 1 |
| Scan 4096 | 518.22 | 519.78 | 517.77 | 520.04 | 0 → 0 |

All five generated short literal workloads used zero allocations in each of four pairings. Fresh construction and join above 22 bytes allocated exactly once at all tested lengths. Optimized sdk_text_join in both archives compares against 23, branches around operator new for short values and has two span memcpy sites. The long-copy regression merits separate analysis of inline_access::copy and range transfer before changing their implementation.

| Provider | Clean SDK build ms | Archive bytes | Driver executable bytes |
|---|---:|---:|---:|
| C++ | 2772 → 2826 | 60254 → 67640 | 26608 → 39136 |
| LLVM | 2887 → 3010 | 77688 → 100566 | 35752 → 44712 |

Clean provider publication includes native compilation with prerequisites already built. Median of three post-warm-up pairs. The last LLVM pair overlapped another compile and was repeated in isolation. Treat these small differences as indicative. The binaries are unstripped. The SDK still has incomplete production API, lifetime, exception and module coverage. Keep the final native std::string comparison separate from this heap-to-inline measurement.
