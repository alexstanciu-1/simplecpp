# C8A — Buffer policy and physical width

Doc Status: planning

Reference d70af7b19. [Contract](../../buffer_storage.md) · [Combined audit](string_c8_buffer_audit.md) · [Physical layout](../../../compiler/05_backend/lowering/sequence_header.php) · [Permanent controls](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/width_check.sh)

## Scope and next decision

The default descriptor-free owner is 16 bytes. The wide owner is 24 bytes. Both use a pointer followed by live and capacity, with alignment eight. The existing retained sequence stays distinct at 24 bytes. Explicit defaults and omitted defaults bind the same canonical application. Width survives substitution, record projection, by-value transfer, forwarding and incremental edits. The existing descriptor-free profile remains opt-in via SCPP_COMPACT_BUFFER=1. The retained profile diagnoses a wide request.

One intrinsic shares the algorithms. C++ templates provide count-width operations internally, with two native symbol sets for LLVM. This adds no Simple C++ monomorphization pass. The same abstract element can be used in both policies in a single shared body. Owner keys in lowering still encode the wide policy as a prefix and some emission paths select counter instructions explicitly. Element lifetime descriptors are shared across widths.

Choose **buffer<byte,23,64>** for the single future concrete string SDK export. The checked LP64 layout calculator gives 24 bytes aligned to eight, with the discriminator at offset 23. This leaves 22 payload bytes plus the terminator. Positive inline capacities still fail preparation pending C8B–C8C. The calculator is tested independently and does not activate inline owners. There is no long_string. The future vector<T> and long_vector<T> may fix the storage policy at the library boundary while retaining shared T. No new public collection types or default switch here.

## dev002 qualification

Clean root default CMake preset with JSON, process and filesystem enabled, PHP 8.5, Clang 18 and libc++. All scratch under the remote home. Focused native runs used ASan and UBSan for C++ and ASan instrumentation for direct LLVM with the existing libc++abi allocation mismatch exclusion. No claim of full-suite coverage.

- Run compact_matrix.php with and without --wide, then native.sh in unified and forced modes and compact_review.sh. Each width covers 28 families × two backends × two modes. Each backend and width sums to 218 shared and six concrete definitions across independent unified applications, versus 224 concrete in forced mode. The same three element transports for nullable string and the large record remain concrete.
- width_check.sh passed 16 backend executions at O0, O2, O3 and Os. Three shared definitions in the mixed same-T group and eleven in wide permutations, zero concrete fallbacks. Also checked inline gate, unsupported width and cross-width reference rejection. The original permutation runner and retained controls passed.
- compact_check.sh passed 32 backend executions and 52 incremental versus fresh edits per backend across four flavors. Lifetime controls cover both widths, over-alignment, live counts, throwing copy rollback, overlapping ranges and failure injection. A wide 2^32-slot request reaches the intercepted allocator and deliberately fails without allocating that memory.
- private_check.sh passed eight positive and 24 checked failure executions. Both independent string bootstraps and all four C7 provider/consumer combinations passed. No string storage migration yet.

## Measurements

Medians from compact_bench.py, O2, 4,096 elements, five builds and 21 timed samples per arm, pinned execution. Two comparisons against the reference compiler with 32-bit storage. Both use matching current generated facts and the same rebuilt runtime archives. This isolates compiler output and excludes building the runtime. PHP wall includes startup. Native includes compilation and link. Timings are descriptive, without a statistical significance claim.

| Pair and backend | PHP wall ms | Lower + emit ms | Native ms | Emitted bytes | Optimized IR bytes | Stripped bytes | int ns/element | byte | constant byte | managed string |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Reference C++ | 126.290 | 1.963 | 300.240 | 19795 | 60990 | 642552 | 0.753 | 1.183 | 1.199 | 148.748 |
| C8A 32 C++ | 124.548 | 1.977 | 302.044 | 21052 | 61362 | 642552 | 0.745 | 1.186 | 1.200 | 148.684 |
| Reference LLVM | 126.129 | 1.707 | 118.770 | 20565 | 35810 | 669520 | 0.367 | 0.464 | 0.243 | 151.748 |
| C8A 32 LLVM | 129.894 | 1.728 | 106.604 | 20961 | 35808 | 669520 | 0.362 | 0.463 | 0.243 | 151.616 |
| Reference C++ | 124.360 | 1.894 | 292.818 | 19795 | 60990 | 642552 | 0.763 | 1.189 | 1.203 | 149.334 |
| C8A 64 C++ | 123.137 | 1.972 | 291.401 | 21073 | 61652 | 642696 | 0.750 | 1.180 | 1.204 | 148.960 |
| Reference LLVM | 124.445 | 1.668 | 105.510 | 20565 | 35810 | 669520 | 0.399 | 0.466 | 0.244 | 151.872 |
| C8A 64 LLVM | 126.547 | 1.724 | 104.015 | 20350 | 33072 | 669520 | 0.375 | 0.464 | 0.241 | 151.438 |

The initial wide LLVM byte loop cost 1.164 ns/element when private scratch was disabled. Reusing the largest required scratch in each activation restored byte throughput. The integer loop still cost 0.700. For private wide reserve the native helper preserves live and reserves exactly max(old capacity, request). Publishing data and the proven capacity after successful return restored the vectorized loop. This depends on exact native heap reserve and must be revisited before changing allocation policy. Applying this rewrite to the default width regressed integer throughput to 0.723, so compact reserve keeps its existing header reload. Both final LLVM scalar groups use 56-byte static frames. The managed copy frame grows from 136 to 152 bytes for two wide owners.

C8B–C8C still need active storage selection, inline promotion and relocation, safe resets, tags, managed rollback, layout-dependent generic locals and fields, scratch qualification and performance measurement. The current compact provider exclusions for nested collections and imported values remain. C8D still needs the SDK binding, ABI qualification and application visibility work from the production audit.
