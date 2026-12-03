# Native query companion reuse

dev002, Clang/libc++ -O2, mold and Ninja with eight jobs. One PHP host file,
one independently callable function per query, unique stable site identities.
Each trial used an empty native directory with a warm toolchain qualification
cache. The edit changed one query plan from identity to adding one to its ID.
The executable output was checked after every build. These are medians of
three complete compiler-plus-native invocations, in milliseconds.

| Sites | Units | Cold ms / objects | Edit ms / objects | No-op ms / objects |
|---:|---|---:|---:|---:|
| 2 | file | 576 / 3 | 560 / 1 | 352 / 0 |
| 2 | site | 574 / 4 | 538 / 1 | 357 / 0 |
| 24 | file | 593 / 3 | 585 / 1 | 354 / 0 |
| 24 | site | 1052 / 26 | 576 / 1 | 354 / 0 |

For N sites the cold and edited host each produced one source registration,
N parses and N body generations. A no-op sent zero requests. Editing rebuilt
only the companion object in grouped mode, or only the changed site's object
in per-site mode. On this small-body workload, keep grouping as the default.
Site objects are available when the consumer values independent native reuse.

Run `python3 -B experiments/query_companions/measure.py file 2 24` and repeat
with `site` against the same configured checkout and native toolchain.
