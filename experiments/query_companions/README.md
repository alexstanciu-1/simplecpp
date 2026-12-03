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

## Reusing blocks in an edited host file

With the default block cache and grouped native layout, dev002 ran
three independent edit sequences in each mode. Disk used the production build
command with its previous bundle. Resident used one live Incremental_Project
with Native_Build after each successful publication. Both used the same Clang/libc++ -O2 and mold
toolchain, eight Ninja jobs and a warm qualification cache. Times below are
median wall milliseconds for the whole compiler invocation through native
completion, or until a diagnostic returned. Program execution was checked
separately. Counts were identical in every repetition and both modes.

| Edit (24-query PHP file) | source / parse / generate | Native objects rebuilt | Disk ms | Resident ms |
|---|---:|---:|---:|---:|
| Cold | 1 / 24 / 24 | 3 | 462 | 456 |
| Insert UTF-8 comment | 0 / 0 / 0 | 0 | 376 | 296 |
| Remove a captured local declaration (cached syntax diagnostic) | 0 / 0 / 0 | 0 | 87 | 8 |
| Change one query body | 1 / 1 / 1 | 2 | 474 | 388 |
| Change one local capture from int to bool | 1 / 1 / 1 | 2 | 460 | 375 |
| Incompatible bool, including provider error offset | 1 / 1 / 1 | 0 | 113 | 28 |
| Restore the last successful source | 0 / 0 / 0 | 0 | 370 | 295 |
| Insert whole-root query between identical projected queries | 1 / 1 / 1 | 2 | 468 | 378 |
| Remove the inserted query | 0 / 0 / 0 | 2 | 451 | 359 |
| Remove comment | 0 / 0 / 0 | 0 | 376 | 295 |
| Change declared schema, affecting emitted bodies | 1 / 24 / 24 | 1 | 467 | 391 |
| Change executable, same emitted bodies | 1 / 24 / 24 | 0 | 399 | 308 |
| No-op | 0 / 0 / 0 | 0 | 359 | 275 |

The two identical query texts capture distinct lambda parameters named `id`.
The inserted query returns a whole model and the surviving two project a field.
The regression checks the values from all three calls and compares the final
emission with a fresh build. To reproduce, run
`python3 -B compiler/tests/provider_block_reuse.py disk --native` and repeat
with `resident`.
