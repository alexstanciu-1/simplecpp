# OpenM3 billing-small

OpenM3 main at `236fde6` has 151,817 bytes of handwritten business code and
94 model definitions. Compared compiler `9754cb9b0` with the application
vector, hash, shared and weak lowering changes on dev002. Billing uses no
unique owner. A separate native PHP-flavor fixture exercises weak lifetimes.

Clang 18.1.3, libc++, C++23, -O2 without debug symbols, Ninja -j10,
driver-selected /usr/bin/ld, prebuilt runtime archive, warm OS caches.
Each cold build starts in an empty output directory. The clean candidate's
Ninja compile command used Clang directly and had no PCH. The following
wall times are medians of three alternating pairs unless specified.

| Action | Previous | Migrated |
| --- | ---: | ---: |
| Cold including model generation and native build | 12.58 s | 12.42 s |
| Five-file resident edit | 1.390 s | 1.376 s |
| Resident reversal | 1.420 s | 1.420 s |
| Reapply after compiler restart | 3.035 s | 3.022 s |
| Unchanged resident request | 93 ms | 90 ms |
| First edit native build, including link | 1.248 s | 1.232 s |
| First edit link | 117 ms | 127 ms |
| Product.Revision integer field, restarted build, one pair | 9.083 s | 8.800 s |
| Execution including launch, 51 interleaved runs pinned to one CPU | 2.348 ms | 2.349 ms |

The five-file edit changes ten exception statements per file, each from one
line to two. The modified strings are checked in the binary and the workload
must print the expected output. Both builds recompiled only the five edited
sources. The previous build compiled four extra partitions of milestone_billing.
The migrated build compiled five objects and linked once. Neither build compiled
or linked on the unchanged request. The layout edit changed Product.phs and
Product.csv.phs and compiled 119 versus 116 objects. Its wall times exclude
regenerating the OpenM3 model. Both binaries passed the workflow.

| Instrumented build (one pair) | Clang frontend summed | LLVM backend summed | Native wall | Link wall |
| --- | ---: | ---: | ---: | ---: |
| Full native rebuild, previous | 64.63 s | 24.04 s | 10.891 s | 132 ms |
| Full native rebuild, migrated | 60.93 s | 24.83 s | 10.580 s | 111 ms |
| Five-file edit, previous | 2.40 s | 1.94 s | 1.714 s | 130 ms |
| Five-file edit, migrated | 2.59 s | 1.97 s | 1.667 s | 113 ms |

Trace runs use -ftime-trace. Frontend and backend are sums across parallel
translation units and cannot be added to wall times. The five-file timings
include exception text edits and exercise split selection. They do not measure
an isolated template-instantiation cost.

Clean generated .cpp and .hpp files shrank from 12,622,194 to 10,151,027 bytes.
The smaller output and reduced full-build frontend work are measurable. The
first-edit difference is only 14 ms, with overlapping individual timings.
This workload offers little evidence of a meaningful interactive speedup.
The end-to-end harness is billing.py. Trial values and rebuilt body-edit
objects are in dev002-billing.json.


For the folder-preserving model, run `python3 billing_business.py <cpp-directory>`
after `billing_layout.py`. It checks the business unit billing/returns.cpp, the
model App.cpp and the Invoice record header, then counts empty and immediately
reopened namespace blocks across every generated header and translation unit.
