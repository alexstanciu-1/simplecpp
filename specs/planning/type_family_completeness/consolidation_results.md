# T-C1 and T-C2 — physical storage and field lifetime

Doc Status: planning

Follow-up to the [consolidation audit](consolidation_audit.md) at `95b50e50e`. The implementation baseline is [Goal T](results.md), `6c38bcc6a`. No provider switch or runtime ABI change.

## Decisions and evidence

[Physical_Storage](../../../compiler/types/physical_storage.php) computes the compact owner's budget for preparation, bound generic arguments and lowering. It memoizes settled record children by identity within a query. Abstract children defer sizing to substitution. The calculation uses the [shared header rules](../../../compiler/types/sequence_header.php) for alignment, heap minima, tag and count. The budget limits a single inline owner. Generic snapshot and aggregate frame limits still apply independently.

The [permanent group](../../../compiler/tests/compiler_capabilities/element_eligibility/budget.phs) checks both generated owner sizes and observable operations. Both emitters agree on these sizes in bytes.

| Owner | Size | Next rejected extent tested |
|---|---:|---:|
| mixed, 85 or dynamic, 85 wide | 2,048 | 86 |
| Record with mixed, 85 | 2,048 | 86 |
| Record with Exception, 127 | 2,040 | 128 |
| byte / int / byte record, 85 | 2,048 | 86 |
| Two variants sharing a string position, 63 | 2,024 | 64 |
| Nested 23-byte wide inline owner, 85 | 2,048 | 86 |
| Nullable string, 128 | 1,032 | — |
| byte, 127 compact and 128 wide | 128 and 144 | 2,044 compact and 2,040 wide |

The old nullable estimate denied the 128-slot string example. Reading its last slot into a string exposed a second bug. Direct destination delivery bypassed extraction and LLVM interpreted the nullable address as an owned string. [String initialization](../../../compiler/05_backend/lowering/strings.php#L307) now leaves nonidentity reads to the prepared conversion.

```php
if ($conversion === value_conversion::identity && self::buffer_read($expr)) {
```

[Record lowering](../../../compiler/05_backend/lowering/declarations.php#L158) publishes one ordered field projection per required layout. Unique fields start shells. A field's case memberships drive local replacement and tag-first range operations. Grouping by payload position preserves order within each case even when unrelated cases reuse later slots. Inactive managed fields use the same reset instruction as optional records. Guarded, tagged and buffer modes remain exclusive. Only a live shell needs replacement cleanup.

```php
foreach ($layout->active_cases as $field => $cases) {
```

The existing native range walk, moved-from shell rules, reverse unwind and authored final release remain intact. Child qualification, physical shape and provider publication still answer separate questions.

## Verification on dev002

- Each installed publisher matched all 830 expectations. Accepted counts were 152/200 for ordinary operations, 228/300 for access, 128/132 for composition and 192/198 for composed access. Each admitted probe reached both emitters. The [original distinctions](results.md#eligibility) between unavailable publications and semantic restrictions remain.
- Four installed provider/client pairings passed 12 groups each with ASan and UBSan, including clean versus incremental child edits, retirement and identity. The budget group additionally checks a missing string as a separate failing process with `carrier_no_value`. The final group rerun included both outcomes on all four pairings. Nine oversized owners per pairing fail during preparation. A field edit takes a previously valid program over budget and restoring it recovers the clean result.
- Archive checks retain 23 methods and three helpers. The documents, exceptions, enums, callable and budget groups have 5, 3, 1, 1 and 1 shared implementations respectively, with zero concrete generic fallbacks in those fixtures. The budget function serves three different element types.
- Native provider checks, generic capabilities, both counter widths, permutation checks, tracked rollback and 16 sanitized nested builds passed. The focused CTest selection passed 156/157. [compiler_stable_hash_native](../../../compiler/tests/stable_hash_native.py#L38) sees numeric/scalars.hpp in the string hash dependencies on both the baseline and this revision. The compiler style check retains 448 pre-existing findings. No full-suite claim.

## Costs

Same [100,000-iteration workload and protocol](results.md#cost-on-dev002) as T. Clang 18.1.3, libc++, C++23, -O1, no debug symbols, one job, system linker, no PCH. Reused installed LLVM runtime archives (pin prefix fc9df8292318) and per-lane caches, fresh output per build. Alternating revision order, one warmup, five measured builds, five executions per build with output 3000000. Medians in milliseconds unless marked. Main-unit traces are separate nested samples and cannot be summed with wall time.

| Metric | C++ T → consolidated | LLVM T → consolidated |
|---|---:|---:|
| Overall build | 1,330 → 1,330 | 890 → 900 |
| Native wall | 1,163 → 1,161 | 731 → 730 |
| Main Clang frontend | 328 → 320 | IR input |
| Main optimizer / codegen | 63.2 / 62.4 → 64.4 / 62.8 | 5.2 / 9.5 → 5.3 / 9.5 |
| Link (LLVM includes publication) | 54 → 53 | 58.9 → 57.6 |
| Unchanged build, three runs | 116 → 111 | 152 → 153 |
| Peak KiB | 129,024 → 129,024 | 113,152 → 113,408 |
| Application source / IR bytes | 58,523 unchanged | 27,203 unchanged |
| Executable bytes | 816,544 unchanged | 816,040 unchanged |
| Execution | 44.552 → 44.680 | 46.450 → 46.818 |

The last build in each lane produced a byte-identical executable to its counterpart. The observed sub-1% execution deltas do not establish a performance change. LLVM native qualification alone took 592 → 586 ms. The unchanged invocations preserved executable mtimes.

A separate disposable Clang -O1 microbenchmark compared the same indirect one-row copy and destruction with an integer and heap string. Ten alternating rounds, five measured batches of 200,000 after warmup. Median ns per pair were 38.60 plain, 38.11 guarded and live, 38.63 tagged and active, 47.80 nested. In an ordinary-only experimental build with both state tests disabled the same plain row took 32.61 ns. This isolates a possible saving of about 6 ns in that loop. It does not explain the complete earlier T regression. No unchecked walk was shipped.

## Remaining work

Review [RT-C](../v0.2_release/runtime_language_audit.md) before changing runtime publication. Keep the six existing optional collection bindings and permitted native structs. Native checkout vector and hash range gaps, optional map delivery, result transports and LLVM application-dependent C++ bindings still need separate inventory. A shared plain-field fast path is performance debt pending representative evidence. No per-record specialization is required by these changes.
