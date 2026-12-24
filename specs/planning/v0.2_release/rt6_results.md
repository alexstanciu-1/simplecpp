# RT6 — Allocation and physical primitives

Doc Status: planning

[Plan and baseline](rt6_audit.md). On dev002, clean default CMake presets, Clang 18, staged libc++ 18, PHP 8.5, 24 test jobs. The baseline was exported from `3e2685a67` without unrelated working tree changes.

## Checkpoint 1

The first run passed 986/990. Regenerated the private authored string include and updated the three generator snapshots. Compared all 129 accepted runtime inventories against the prior snapshots. Only the new physical storage header and inventory changed. All four failed gates then passed. The full runtime generator replay also rejected 244 negative cases.

The [provider fixture](../../../compiler/tests/compiler_capabilities/rt6/storage.cpp) passed ordinary and ASan/UBSan builds. It wraps all six allocation and release symbols. Empty capacity, invalid alignment and overflow make no requests. Forced first and second sparse allocation failures leave an empty destination and no live region. Failed dense growth preserves the prior block and value. The existing compact lifetime fixture passed sanitizers including inline spill, managed rollback and 64-byte alignment. Installed sparse tests passed four variants for all four publisher/consumer pairs. Installed ownership tests passed all four pairs including no-op, changed layout, clean and reverted compilation.

Compact benchmark medians at 4,096 elements, five builds and 21 measured executions, no LTO. Both checkouts used the default archive set with the unused optional JSON archive omitted from the benchmark driver.

| Build | Lower and emit ms | Native and link ms | Integer ns | Byte ns | Prepared byte ns | Managed ns |
|---|---:|---:|---:|---:|---:|---:|
| Baseline C++ | 2.152 | 306.16 | 0.743 | 1.387 | 1.194 | 105.60 |
| RT6 C++ | 2.193 | 309.79 | 0.735 | 1.179 | 1.195 | 106.84 |
| Baseline LLVM | 1.905 | 95.36 | 0.357 | 0.256 | 0.244 | 109.35 |
| RT6 LLVM | 1.925 | 98.32 | 0.363 | 0.464 | 0.242 | 109.80 |

LLVM optimized application IR was identical after removing the two filename lines. A controlled relink inserted 16 bytes of text before the unit. Over nine repetitions the RT6 byte loop moved from 0.462 to 0.255 ns, with the baseline moving from 0.255 to 0.242. The original slowdown is reproducible and sensitive to code placement. No production padding or flag changes.

## Checkpoint 2

The [pending block](../../../compiler/05_backend/native/owner_support.hpp) holds the single unpublished allocation obligation for the exact and dynamic paths. Its nonthrowing header initialization precedes payload construction. Throwing construction unwinds the guard. Publish only after construction succeeds. Retire completed fields through existing evidence, then dispose once with the original alignment. The separate control uses class allocation functions and the independent byte-array pair. Foreign callbacks retain their own disposal rules.

The private exact bridge accepts the two possible LP64 offsets, 8 and 16. The formerly unchecked intermediate offset 9 fails before allocation. The [archive crossing test](../../../compiler/tests/compiler_capabilities/rt6/owners.cpp) verifies invalid sizes, throwing construction, last strong and delayed weak releases and ordinary unique disposal against the checkout and both installed archives. Rebuilding the LLVM visibility index moved one declaration in publication order. Every body and dependency was identical. Four exact drop/replace bodies still inline ordinary delete, matching the fixed provider. The main branch exact allocator is an archive declaration. No O2 side-branch allocation body was imported.

The threaded executor passed validation, interruption and recovery, O0 through O3 and switching. All four import profiles passed clean and incremental checks including replacement, withdrawal, damaged SDK and archive-only fallback. Both backend traces matched B2RXD1B1Y and D1D2D3D4rollback with and without sanitizers. All four installed publisher/consumer pairs passed sanitized execution and no-op, changed, fresh and restored builds. Both backends matched baseline allocation CSVs exactly across seven workloads, including 16 requested bytes for a tiny exact owner and 136 retained for the large expired owner.

### O3.1 handoff

For the isolated prototype only, use a zeroed eight-byte typed header with 32-bit fields at offsets 0 and 4. Supply checked aligned prefix, payload extent and block alignment to pending_block. Use storage only for inactive construction and project live payloads after publication. The runtime policy owns expiry and pool state. Keep the saved index across callbacks and reacquire by index. The escaping edge is the rollback label in [construct_members](../../../compiler/05_backend/lowering/methods.php#L214) before the scoped rollback_members call. Constructor-local callbacks see a zero strong count. Caught exceptions that resume construction must preserve the observation. The production compiler has no pool action on that edge. Keep RT2B and the production ABI unchanged.
