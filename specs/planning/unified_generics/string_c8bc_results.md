# C8B–C8C — Inline buffer lifetime and visibility

Doc Status: planning

Reference `2a50e3068`. [Audit](string_c8bc_audit.md) · [Storage contract](../../buffer_storage.md) · [Permanent checks](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/inline_check.sh)

## B4 checkpoint and subsequent verification

1. **B1.** Positive N is available under the existing descriptor-free profile. The canonical type and substitution preserve N and W. The qualified little-endian LP64 storage uses a trailing tag. Through 127 elements the low seven bits encode the live count. Larger owners use a separate unaligned count immediately before the tag. A wide 23-byte owner occupies 24 bytes including the tag. Heap-only 32/64 owners stay 16/24 bytes. The compact heap has no spare capacity bit, so even one inline byte requires at least 24 bytes.
2. **B2.** Shared native operations select the active alternative, use explicit child layouts and retain no pointer into the owner. Heap moves steal the allocation, inline moves relocate the live prefix and finish moved-from lifetimes. Truncate and clear preserve capacity. A full inline append raises the same checked failure as a full heap append.
3. **B3.** Growth and range transfer reuse the existing acquisition and rollback code. It now distinguishes embedded storage from an allocation to release. Tested self-promotion, all storage pairings, allocation failure, throwing on each of four acquisition positions, 64-byte alignment in the native harness, overlap, empty and invalid ranges, independent copy, moves and exact live counts.
4. **B4.** A symbolic count alone now requests layout evidence. Mixed N/W with the same T, multiple independent descriptors and record methods share implementations. The first snapshot probe could deliver directly to its caller. A stronger save-before-replacement test exposed fixed 24-byte scratch for a 560-byte owner. Descriptor-sized storage now follows the saved value through replacement. The mixed group grew from five to six shared definitions. Each permutation group retains eleven. No concrete fallback in these three groups.

The current implementation uses the existing 2,048-byte budget as a conservative per-owner limit. Flat records charge at least one word per scalar field. Shared binding checks the snapshot count against the largest inline owner plus alignment padding. This can decline sharing before the actual limit. It is not a bound on total function stack usage. Existing internal keys still encode owner policy for physical signatures. Resolved places carry a single policy, and shared bodies take child geometry from the forwarded descriptor. No user constant generics, new public string type, changed default or automatic monomorphization.

## dev002 qualification

Clean default CMake preset with JSON, process and filesystem, PHP 8.5 and Clang 18.1.3 with libc++. Disposable work under the remote home. Focused validation with ASan and UBSan for C++ and ASan instrumentation for direct IR. As in C8A the runner suppresses libc++abi allocator mismatch reports. Native archives were built by the preset. The focused native lifetime harness separately instantiates the templates under sanitizers.

- Generate `compact_matrix.php` with and without each of `--inline` and `--wide`. Run each set with `native.sh` in unified and forced modes, then `compact_review.sh`. All 448 executions passed (28 families × 4 policies × 2 modes × 2 backends). Per backend and policy, 218 shared and six concrete definitions across independent unified programs, 224 concrete in forced mode. Nullable string and the large managed record each retain three concrete element transports.
- The inline test runner passed 32 executions across O0/O2/O3/Os. Includes mixed widths, permutations, record rollback, argument effects, abandonment and generic snapshots. Native checks include the 127/128 count transition. Incremental buffer runs matched fresh builds on 64 edits per backend across four flavors. Replayed heap-only width, compact, retained, range, permutation and private-header controls. Updated the obsolete retained diagnostic for a type argument in the inline-count position.
- Existing basic, methods, replacement, fields and destinations matrices passed their expected classifications and 154 grouped backend executions. The two independent bootstraps and all four C7 SDK provider/consumer pairs passed. No full CTest claim.
- The first scalar inline matrix exposed a label/SSA collision on LLVM range growth. Renaming that local and rerunning the complete matrix cleared it. After splitting the LLVM support archive and sharing the promotion path, repeated 112 inline unified runs, the inline groups, lifetime checks and SDK checks with the new archive.

## C1 observations

The first terminated 22-byte loop took 207.86 ns in C++ and 150.14 ns in LLVM. Inlining the small C++ projections, folding concrete offsets, guarding reserve and skipping trivial inline release made a fixed local compile to `and i64 ..., 255` and return on both targets. Both x86-64 objects reduce this to `movzbl %dil,%eax` and `ret`. The borrowed probe reads the tag once at offset 23, checks for an empty prefix and loads the heap pointer only on the long path. Both backends produce the same successful assembly there.

The first LLVM loop reloaded and merged the heap count on each inline append. Keeping the checked append and publication together in each mode shortened that dependency chain. The dynamic loop still checks mode and spare capacity. Allocation and managed rollback remain in helpers. The small, borrowed and variable-size functions use 0/8/104 bytes of static stack in C++ and 0/8/40 bytes in LLVM. C8A wide heap figures were 40/8/40 and 40/8/72 respectively. These exclude called frames.

## C2 measurements

Use `compact_bench.py OUT REF --baseline-compact --inline` with a separate C8A compiler and its preset archives. Omit `--inline` for the unchanged default-width control. Five build samples and 21 timed samples per arm, O2, no LTO, timed driver pinned to CPU 6. The driver checks sums, counts calls to ordinary operator new and reports medians per complete construction, append loop, zero terminator, scan and release. A separate fixed-size probe uses a runtime input byte. This is a private storage workload. The SDK and production string still have their prior implementations.

Median ns per call, including the terminator. The fixed case has a single payload byte and a compile-time length.

| Payload | C8A C++ | Inline C++ | C8A LLVM | Inline LLVM |
|---|---:|---:|---:|---:|
| Fixed | 18.556 | 1.173 | 20.326 | 1.180 |
| 0 | 17.892 | 7.544 | 19.532 | 4.482 |
| 1 | 17.607 | 7.968 | 20.219 | 5.471 |
| 21 | 36.148 | 29.349 | 23.271 | 47.052 |
| 22 | 37.119 | 29.837 | 23.709 | 48.540 |
| 23 | 39.112 | 49.252 | 23.146 | 55.109 |
| 24 | 39.835 | 50.749 | 23.448 | 55.921 |
| 256 | 307.105 | 447.051 | 51.766 | 328.795 |

Wide heap performed one allocation per call throughout. Inline performed zero through 22 payload bytes, then one. Checks include the live zero slot in both arms. No C8A runtime compilation is included in the following per-application measurements. Native time includes compiling the emitted operations and linking against prebuilt libraries. PHP wall time includes startup, frontend, lowering, emission and writing. Lower/emit is a subset.

| Arm | PHP wall ms | Lower/emit ms | Native + link ms | PHP peak bytes | Emitted bytes | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|---:|---:|
| C8A C++ | 127.375 | 1.895 | 278.112 | 23741360 | 19278 | 28087 | 639656 |
| Inline C++ | 126.288 | 1.949 | 295.853 | 23792120 | 29058 | 36060 | 640088 |
| C8A LLVM | 125.335 | 1.327 | 77.044 | 23899144 | 12659 | 14081 | 660736 |
| Inline LLVM | 124.264 | 1.415 | 76.682 | 24021024 | 26926 | 15202 | 666800 |

The unchanged default-width benchmark emits byte-identical operations to C8A in both languages. The first implementation grew the heap-only LLVM binary by 11,008 bytes. A separate support archive member and reuse of the range promotion helper reduced this to 32 bytes (669,520 to 669,552). The C++ executable remains 642,552 bytes. Default-width 4,096-element words/bytes/constant-byte/managed loops in ns per element were 0.851/1.264/1.293/155.753 before and 0.855/1.261/1.293/153.882 after for C++, 0.457/0.482/0.280/157.807 before and 0.460/0.483/0.280/157.510 after for LLVM.

## Review before C8D

Keep the storage policy. Do not select it for production yet. Investigate whether a stable local can keep its active pointer, count and limit in registers across a proven non-escaping append loop and publish only at required observations. Include promotion, argument effects, aliasing and unwind edges. Compare with growing once and transferring a validated range, which better represents literal append. Investigate the 104-byte C++ variable-size frame and avoid charging managed range machinery on a trivial reserve when it can be folded. Leave the six existing generic transports, imported and nested collection elements, SDK selection and the separate std::string comparison as explicit follow-ups. No conclusion about production string throughput follows from this microbenchmark.
