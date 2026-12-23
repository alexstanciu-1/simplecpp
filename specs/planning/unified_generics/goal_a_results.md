# Goal A — safe append and runtime composition baseline

Doc Status: planning

[Roadmap](runtime_roadmap.md) · [Initial audit and migration inventory](goal_a_audit.md) · [Reproduction](../../../compiler/tests/compiler_capabilities/unified_composition/runtime_composition/README.md)

The comparison uses `d7ac64133` and the same runtime archives on both sides. Goal A changes how the compiler delivers an already widened word to a fresh vector slot. It leaves the source contract, native ABI, collection layout, growth policy and generic eligibility unchanged. No production buffer intrinsic has been introduced.

## A1 and A2 — recovered evidence and publication

All 20 [reference files](../../../experiments/buffer_reference/README.md) match the parked commit byte for byte. The original integer buffer depended on a vector. Its hash fixtures use dummy values for unoccupied slots. These are useful controls for growth, checked access, grouped probing and traversal. The new buffer will need independent storage with inactive slots.

Regenerating 14 profiles reproduced the [type inventory](goal_a_types.csv) and [direct function keys](goal_a_bindings.csv). Core publishes 42 types and 150 direct keys. Combined publication has 93 types and 394 keys. Keys measure dependencies, not distinct generic implementations. The audit separately covers methods and consumers.

The 28 nesting probes on each backend include declarations, generic round trips and four populated cases. Both compiler revisions agree.

| Runtime publication | Emitted per backend | Blocked per backend | Native evidence |
|---|---:|---:|---|
| JSON, process and filesystem | 18 | 10 | All 36 executions per revision passed |
| Combined, including regex | 17 | 11 | Emission only |

- Triple integer vectors and nested struct and class vectors use shared generic bodies. The populated nested hash still specializes.
- Three vectors of hashes fail element admission in both forms. A hash of record vectors lacks local lowering and parameter storage. The narrow integer hash lacks runtime publication.
- Publishing the concrete nested string vector with regex changes an executable shared round trip into a function lowering failure. Its empty declaration still emits. Keep this profile pair as a migration test.

## A3 — choosing the destination of a copy

For `$v[] = $v[0];` the right side supplies a value under the element's ordinary copy contract. Copying a handle retains the same object. Replacing the original string leaves the appended value intact. An implementation can construct directly at the destination if the source stays live, effects occur once in order and failure leaves the correct state. In particular, growth can invalidate a borrowed slot before a late read.

[Lowering](../../../compiler/05_backend/lowering/element_collections.php) carries the existing private staging word through the collection operation. [C++](../../../compiler/05_backend/emit_cpp/generics.php) checks that the selected input actually points at it. [LLVM](../../../compiler/05_backend/emit_llvm/sequences.php) shares capacity and publication code with scalar record append.

```php
if ($input && !$hash) $input = $this->slot_input($input, $element, staged_word: $staged_word);
```

```php
. $flow->call("ptr @scpp_seq_fresh_slot(ptr $base, i64 8)", '', $actions)
```

Only that independent full word qualifies. With spare capacity the backend stores it directly. On growth it uses existing checked allocation, obtains the new data address and writes before publishing the count. Managed and potentially aliased inputs keep the snapshot path. A generic indexed read may still acquire a temporary before append. The single-copy native alias check does not imply every source expression performs one physical copy.

In the optimized 32-append function, C++ replaces the loop's append_copy call with growth-only grow_one. LLVM replaces scpp_seq_append_snapshot with growth-only scpp_seq_fresh_slot. Checked indexing and destruction remain. An exploratory LLVM spare-only version measured 131.80 ns for 32 and 26.02 ns for one. Adding checked growth measured 126.86 and 24.43 ns. The final paired measurements below include the shared LLVM emission refactor.

## A4 — qualification and cost

[Append data](goal_a_append.csv) · [Collection controls](goal_a_collections.csv) · [Destination controls](goal_a_destinations.csv)

Medians on dev002, Ryzen 9 5950X, PHP 8.5.12 with Xdebug off, Clang and LLD 18.1.3, C++23 libc++, -O2 -g0, split units without LTO. Serial builds, one linker thread, reused driver and runtime archives, no PCH or compilation cache. Executions pinned to logical CPU 6. The paired test interleaves nine builds and 33 executions per variant. Both control suites use three builds and eleven executions per variant. Together these give 132 timed builds and 484 executions, excluding inspection builds. Each execution runs nine workloads.

| Backend | Appends | Whole sequence ns, before → after | Total build ms | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|
| C++ | 1 | 23.475 → 20.353 | 512.09 → 511.72 | 55,191 → 56,196 | 640,032 → 640,096 |
| LLVM | 1 | 26.433 → 24.419 | 300.85 → 298.57 | 40,944 → 43,350 | 658,120 → 658,200 |
| C++ | 32 | 203.274 → 91.960 | 514.02 → 519.06 | 56,535 → 57,997 | 640,112 → 640,192 |
| LLVM | 32 | 246.270 → 127.023 | 298.01 → 305.62 | 42,646 → 45,168 | 658,184 → 658,296 |

Time includes creation, append, verification and destruction. The 32-element sequence fell 54.8% and 48.4% respectively. The general collection workloads changed by at most 1.1% between visible builds. Very short unrelated destination controls varied more, including C++ constant delivery from 1.11 to 1.67 ns in one control run. No general speedup is inferred.

| 32 appends, ms | PHP | Clang frontend | Backend | Optimizer | Link | Native wall | PHP peak bytes |
|---|---:|---:|---:|---:|---:|---:|---:|
| C++ before | 125.39 | 243.07 | 48.55 | 29.23 | 49.67 | 389.98 | 24,161,448 |
| C++ after | 124.19 | 242.81 | 50.76 | 30.77 | 48.73 | 395.14 | 24,166,392 |
| LLVM before | 125.90 | 24.52 | 38.73 | 19.93 | 45.22 | 171.32 | 24,334,984 |
| LLVM after | 125.47 | 26.86 | 40.29 | 20.94 | 48.58 | 181.96 | 24,347,768 |

The optimizer is inside backend time. Clang traces are cumulative across units, including native support. PHP includes lowering and emission. Wall times include process overhead. Medians need not sum.

### Correctness and implementation counts

- All 48 [matrix suites](goal13_matrix.csv) reproduced Goal 13's current columns. Of 4,518 applications, 4,278 shared, zero specialized and zero had a unified lowering gap. There were 32 semantic rejections, 76 unavailable publications and 132 arity limits. The forced control retained 4,087 specialized applications and 191 lowering gaps. Historical before columns refer to Goal 12 and are excluded from the comparison.
- All 4,472 grouped executions passed across shared, visible, inline and forced routes, including 472 intended checked failures. The [physical groups](goal13_physical.csv) used 76 shared bodies and no concrete bodies for 536 applications across 57 programs. Forcing specialization produced 646 bodies. All 570 physical program runs passed, including the reference. The sharded runners were consolidated into replay.sh after execution. Its comparison script checked the saved logs.
- The append harness passed 40 runs at -O0, -O2, -O3 and -Os across the backends. It exercises allocation failure, spare capacity, signed and unsigned widening, growth, over-alignment, throwing copy, aliasing and cleanup. Seven vector fixtures passed at -O0 and -O2 across all four routes. Incremental checks passed 516 comparisons plus rollback controls. See reproduction notes for sanitizer scope.
- The first default suite invocation omitted required toolchain headers. After restoring the include environment, 975 of 982 passed under the default preset at -j24. Three environment-sensitive checks passed separately with the extra include path removed. The four remaining failures match [Goal 13](goal13.md) — 413 unchanged style findings, G1 default generator drift, frozen string artifact drift and a missing scalar baseline key. No frozen expectations were changed.

### Review before B

Keep the existing managed fallback until the buffer can preserve an aliased source through growth or stage it safely. Require inactive storage, checked capacity, alignment, rollback, escaped ownership and recursive destruction before moving string algorithms. The current specialization, publication and arity boundaries remain visible in the controls.

### Change inventory

Lines added / changed / removed against `d7ac64133`, pairing replacements within each diff block. Compiler 48 / 14 / 6, tests 454 / 16 / 25, documentation and evidence 592 / 1 / 0, examples 0 / 0 / 0. The isolated reference adds 1,457 historical lines separately. No generated compiler or runtime changes.
