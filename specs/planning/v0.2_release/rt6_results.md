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
