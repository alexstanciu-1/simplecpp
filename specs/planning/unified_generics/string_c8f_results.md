# C8F — Capacity-preserving buffer delivery

Doc Status: planning

[Audit](string_c8_buffer_delivery_audit.md) · [Contract](../../buffer_storage.md) · [dev002 medians](string_c8f_measurements.csv)

## Delivery decisions

- F1. Explicit moves preserve the live prefix and exact reserved capacity. An independent copy still has unspecified capacity. The original one-byte local probe with 4096 slots now observes 4096 for ordinary local return, explicit return and assignment on both backends. Before C8F, assignment returned 23 on both and LLVM explicit return returned 23.
- F2. Shared sequence lowering adopts fresh by-value results, transfers prepared consumed buffer owners and snapshots ordinary borrowed values. Immediate replacement takes the source directly. Arguments and initializers that need independent storage acquire an empty guarded slot, then transfer at the original evaluation point.
- F3. The same choice reaches writable references, conditional arms, fields and by-value calls. C++ value parameters can be represented as references. Using std::move avoids reference collapse. LLVM delivery now calls replace directly instead of copy followed by replace. Return across finally uses the ordinary typed empty slot, replacing an incorrect managed-element guess for retained storage and missing inline policy for compact storage.
- F4. The grouped [delivery fixture](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/delivery) exercises empty promoted, short promoted and full prefixes, live destination replacement, self-move, ordinary copy independence, managed inline and heap storage, arguments failing after acquisition, unchanged destination on failure, fields, data record construction, conditional arms, nested returns, finally and generic calls.

## dev002 results

Reference f1c073315 and candidate, Clang 18, libc++, O2, PHP 8.5, compact profile with unified generics. Run append_bench.py OUT --thin --reference ROOT as in [C8E](string_c8e_results.md), using the C8F driver for both compilers. Three shuffled compilation samples and 15 shuffled executions pinned to CPU 6. The native driver supplies isolated value slots. One round trip transfers the same owner twice. Assertions count wrapped operator new calls and check bytes, source emptiness and original allocation identity after the round trip. Heap-backed fill (n > 23) went from two allocations to one. Heap round trips went from two to zero. Inline cases remained allocation-free.

| Workload, ns per invocation | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Fill and deliver 22 | 21.09 | 13.18 | 22.89 | 13.40 |
| Fill and deliver 256 | 41.72 | 23.69 | 58.03 | 27.17 |
| Fill and deliver 4096 | 175.32 | 155.53 | 190.36 | 104.90 |
| Round trip 256 | 60.10 | 16.88 | 62.25 | 16.89 |
| Round trip 4096 | 162.56 | 16.88 | 164.66 | 16.93 |
| ThinLTO round trip 4096 | 161.71 | 15.29 | 161.03 | 15.27 |

For C++ and LLVM respectively, median lower/emit times went from 2.72/2.19 to 2.62/2.11 ms and native compilation plus link from 337/101 to 325/98 ms. Stripped executable sizes changed by −1472/+80 bytes. These small build-time differences do not establish a compiler speedup.

## Qualification and boundaries

- 40 focused sanitized executions passed across C++ and LLVM, O0/O2/O3/Os, retained storage and all four compact policy combinations. As in C8E, generated C++ gets ASan and UBSan, direct IR gets ASan, with allocator mismatch suppression for the existing toolchain. Preset archives are ordinary builds.
- 76 incremental versus fresh edits per backend across four producer flavors, including a fixed producer with a PHP-flavor consumer switching copy → move → copy. All passed. Replayed compact, inline, private-header, width, retained, range and permutation controls, independent bootstrap and mixed-backend SDK tests.
- All 448 existing matrix executions passed. Each policy and backend still has 218 shared and six concrete definitions across independent unified programs. The new by-value generic capacity reader and Movable return probe each use concrete lowering in the compact inline fixture. Their successful execution does not demonstrate descriptor sharing. No change to generic admission, ABI or production defaults.

## Layout-sensitive controls

The matched binaries show a repeatable separate 4096-byte scan regression from 1357 to 2705 ns in C++ and 1807 to 2703 ns in LLVM. ThinLTO C++ terminated also went from 983 to 1940 ns. Normalizing addresses, padding and relocation targets showed the same scan and terminated instruction sequences in each before/after pair. Moving scan before fill in the disposable benchmark put LLVM scans at 1809/1811 ns and C++ at 1363/2714 ns. Rebuilding the C++ test units with diagnostic-only 128-byte function alignment gave 1824/1805 ns for scan. This supports code placement sensitivity. The slowdown in the default binaries remains real, and the ThinLTO terminated effect is unresolved. No alignment flag was added. Investigate scan lowering separately before extrapolating these numbers to a production string.
