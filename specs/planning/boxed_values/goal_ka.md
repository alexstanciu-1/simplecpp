# Goal K-A — Physical descriptors and generic composition

Doc Status: planning

Start here after reviewing the [audit](audit.md) against the current branch. Qualify `mixed` and `dynamic` as ordinary managed Elements. Update the owning contracts first, including [boxed values](../../boxed_slice.md), [generic publication](../../authored_libraries.md) and [buffer storage](../../buffer_storage.md) where applicable. Keep operator changes for K-B.

## Stages

See [K-A results](ka_results.md) for the A2 checkpoint, installed and retained provider differences and measurement limits.

- [x] **A1 — Lifetime evidence.** Verify both private types and published wrappers for copy construction, nonthrowing relocation, destruction and safe replacement. Derive common facts from validated bindings. Prove inactive storage, retirement and transfer before promising them. Keep source permissions separate. Check composed field evidence, failure and rollback.
- [x] **A2 — Physical supply.** Reuse the common descriptor prefix, managed copy, drop, relocation and replacement operations. Qualify value, scratch, projected field and range transport independently. Derive size and alignment from target facts and verify LLVM agreement. Preserve current layouts and native ABI. Keep the descriptor outside each value.
- [x] **A3 — Shared generic calls.** Exercise implicit and explicit Element, explicit Copyable, locals, returns, managed snapshots, record fields and method forwarding. Test one, two and three independent parameters, including reordered descriptors and mixed ordinary and boxed peers. Preserve less restrictive explicit constraints. Check that copies of mixed tables detach on write and dynamic copies retain identity.
- [x] **A4 — Collections.** Qualify buffer, vector and hash value storage through the common providers. Check actual SDK publication independently of standalone preparation. Cover initialization, aliasing append through growth, indexed replacement, repeated construction, removal, clear, traversal, nested compositions and unwind. Keep existing key rules. Avoid per-combination implementations. Record any legacy publication limits separately.
- [x] **A5 — Verification and measurement.** Update the eligibility matrix and add grouped permanent coverage. Test current production and installed SDK paths, both families together and individually where available. Run C++ and LLVM on dev002, including native execution, sanitizer checks and incremental edit, failure, recovery and fresh equivalence. Record any unavailable configuration explicitly.

## Minimal implementation-count regression

```php
function duplicate<T>(T $x): T where T: Copyable {
    return $x;
}
$x mixed = 1;
$y dynamic = 2;
$a = duplicate($x);
$b = duplicate($y);
echo (int)$a, (int)$b;
return 0;
```

Expect stdout `12`. Repeat with implicit Element and explicit Element. For each declaration independently, check one shared body and zero concrete fallbacks before optimization. Count required providers and adapters separately. A type-specific provider is not another implementation of the algorithm.

## Review gate

| Evidence | Target |
|---|---|
| Eligibility | Both families and otherwise eligible records containing them satisfy Element. Integer and HashKey remain denied. |
| Lifetime | Balanced cleanup for normal, early and exceptional exits. No published partial suffix, double release or raw copying of managed values. |
| Semantic behavior | Scalar and null copies, embedded-NUL text, tuple immutability, mixed detachment and dynamic alias visibility survive relocation. Break intentional cycles in fixtures. |
| Architecture | No payload-kind dispatch in generic storage algorithms, per-value descriptor pointer, new public constraint or silent specialization. |
| Measurements | Compare matched baseline and candidate builds for compilation time, peak memory, execution, IR and binary size. Record layout, implementation, adapter and fallback counts. Separate new coverage from comparable workloads. |

Use the [repository validation rules](../../../AGENTS.md). Keep generated cases and benchmark artifacts outside Git. Review measurements, residual fallbacks and any source-contract questions before K-B.
