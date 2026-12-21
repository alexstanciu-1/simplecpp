# C5 — Static literal bytes and scoped byte views

Doc Status: planning

[Audit](string_c5_audit.md) · [Contract](../../string_slice.md) · [C4 measurements](string_c4_results.md) · [SDK tests](../../../runtime_next/string/tests/run.sh)

## C5.1–3

The contract permits an identity literal to supply its decoded bytes and length without acquiring temporary ownership. Preparation identifies the literal side after ordinary conversion selection. Lowering folds two literals and canonical literal length. For one literal it acquires the other operand exactly once through existing string lowering. The comparison consumes the live place immediately. Owner pairs retain the snapshot rule for a potentially mutating RHS.

Both emitters share byte projection with native calls. Equality checks length before reading. Ordering compares the common unsigned prefix and uses length to break ties. Only the sign reaches ordering and spaceship normalization. The private SDK exposes the same data projection as production. No public type, escaping pointer, stored view, runtime switch or production ABI change.

The nine-function audit probe dropped from nine to three optimized literal constructor sites on each backend. Compound append, concatenation and a switch case still constructed strings. The literal length with embedded zero returned 4. In the compact consumer both optimized assemblies tested length then compared four bytes with `cmpl $1660969569` (0x63006261). Neither called memcmp at that site.

## C5.4 on dev002

C4 at `2b2211daa` versus C5. Clang 18, libc++, x86-64, CPU 6, O2 without LTO. [Interleaved loop](../../../runtime_next/string/tests/stages.py), one warmup, nine timed samples of one million calls and separate allocation counting. Rows name provider then consumer. Times are median ns per exercise.

| Pair | C4 | C5 | Less time | Executable bytes C4 → C5 |
|---|---:|---:|---:|---:|
| C++ / C++ | 78.34 | 64.58 | 17.6% | 25648 → 25648 |
| C++ / LLVM | 84.77 | 67.26 | 20.7% | 31000 → 31040 |
| LLVM / C++ | 80.84 | 65.65 | 18.8% | 25576 → 25576 |
| LLVM / LLVM | 87.18 | 70.06 | 19.6% | 30928 → 30968 |

All four went from four allocations to three. Initial ownership, independent copy and self-append growth remain. The native short-string control took 15.48 ns with zero allocations. The compact SDK still lacks inline storage. Production already has inline storage, so this allocation reduction applies to the candidate.

The unchanged owner-pair control at lengths 4/22/4096 took 3.839/3.842/42.988 → 3.845/3.843/40.694 ns for C++ and 4.065/4.058/40.412 → 4.058/4.058/43.514 for LLVM. The long samples moved in opposite directions. No general improvement inferred.

| Consumer metric | C++ C4 → C5 | LLVM C4 → C5 |
|---|---:|---:|
| Emitted bytes | 1193 → 1299 | 2779 → 3371 |
| Optimized IR bytes | 6954 → 6889 | 3780 → 4214 |
| String slots | 3 → 2 | 3 → 2 |
| Stack subtraction excluding saved registers | 80 → 48 | 80 → 48 |
| Static SDK calls including unwind | 15 → 13 | 14 → 13 |
| Literal construction sites | 2 → 1 | 2 → 1 |
| Consumer object bytes | 2936 → 2848 | 2680 → 2640 |
| Provider archive bytes | 33176 → 33366 | 43444 → 43634 |
| Clang compile ms | 273.46 → 267.55 | 21.64 → 21.96 |

Compile timing covers emitted consumer to object only, alternating baseline and candidate, seven measured rounds after warmup. Small differences give no clear compile-time win. LLVM emits extra branches for guarded data access. The separate visibility experiment passed all twelve configurations. Full imports reduced execution from 62.7–68.3 to 48.0–50.6 ns while executor time grew from 13.95–15.05 to 30.16–36.89 ms. Defaults unchanged.

## Verification and next decisions

Run the SDK boot, run, SANITIZE=1 run and recovery scripts as in C4. Run compiler/tests/compiler_capabilities/native_abi/run.sh with mysql and unified_composition/edits.php with a fresh root per backend, backend, visibility policy and --literal-views. Seven incremental edits per backend matched clean emission, including recovery. Core and MySQL cold, warm and clean builds passed on both backends. All four SDK pairs passed release, sanitizer and injected allocation checks. Each of the first three failed allocations unwound to the live baseline and permitting three succeeded. Coverage includes an embedded zero beyond inline capacity, a throwing index in a temporary producer, unsigned bytes, empty inputs, reversed comparisons, short circuit and mutation.

The default suite initially passed 986/997. Three environment-sensitive tests passed in isolation and two strlen checks passed after updating their emitted-code assertions. The same six issues as C4 remain (compiler_style, compiler_mysqli_native, compiler_json_native, generator_parity, runtime_family_contract, scalar_contract). No additional normalized style findings.

Next consider append from statically disjoint literal bytes with checked growth and rollback. General borrowed sources can alias a growing destination. Review concatenation and switch/match separately. Keep the compact size guard and separate size/data calls under review. No inline storage or production provider migration in C5.
