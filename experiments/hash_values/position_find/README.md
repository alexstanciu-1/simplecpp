# Cost of the position-index lookup result

Measured on dev002, Ryzen 9 5950X, CPU 6, Clang 18.1.3 and libc++.
The production library came from a clean build of commit `47ffff815`.
Construction and query generation happened before measurement. Each lookup
consumed the returned position or used -1 on a miss, equivalent to the
ordinary immediate `find(key) ?? -1` consumption of a scalar.

| 4,096 int64 IDs, stride 2 · ns/lookup | Production nullable | Raw position | Inline optional | Production − raw |
| --- | ---: | ---: | ---: | ---: |
| Hash hit | 20.45 | 7.59 | 8.53 | +12.86 |
| Hash miss within range | 16.15 | 13.03 | 14.19 | +3.12 |
| Hash miss outside range | 14.20 | 11.19 | 12.35 | +3.01 |
| Direct hit | 13.81 | 1.46 | 1.90 | +12.35 |
| Direct miss within range | 3.98 | 1.46 | 1.45 | +2.52 |
| Direct miss outside range | 4.21 | 1.68 | 1.45 | +2.53 |

Across 64 and 4,096 IDs, strides 2 and 128, and int32, uint32 and int64,
the production-minus-raw hit cost ranged from 12.50 to 16.45 ns for hash
and 11.96 to 13.30 ns for direct. Miss overhead ranged from 2.07 to
3.12 ns across both strategies. These deltas include the complete return
and consumption path. They do not isolate allocator time.

The independent allocation census observed exactly one 32-byte allocation
request and one free per production hit, zero on misses, and zero for either
experimental result on every path. Requested bytes exclude allocator metadata.
The published carrier allocates its storage on a hit, and its destructor
releases ownership. A miss returns its empty state. A private sentinel or an
inline optional could carry an immediately consumed position. An escaping
source-language nullable would still need its ownership and pinning semantics.

## Reproduction

Build the default runtime at the commit above. With the experiment directory
under the repo root, run `bash experiments/hash_values/position_find/run.sh`.
Use `BENCH_CPU` to choose another available CPU. The variants are compiled in a
separate translation unit at -O3 without LTO. They use the production table layout,
construction and probe body and replace only the lookup return representation.
Each path verifies the expected checksum for all three representations.

The timing executable runs nine rounds per shape, rotating method order, with
12 passes over 32,768 deterministic random queries per sample. The table reports
the median. Hits, holes between IDs and keys below the minimum are measured
separately. The counting executable replaces scalar new/delete and counts one
pass with the same queries. Use `time.csv` for timings and `heap.csv` for counts.

## Immediate coalescing on dev002

Run `bash experiments/hash_values/position_find/run.sh coalesced` with the optimized
compiler and runtime. This mode extracts the compiler-emitted `find(key) ?? -1`
expression for each key width and runs it against the production index. The raw
control uses the same probe body with a sentinel result. Index construction,
checksum validation and query generation are outside the timed interval.

| 4,096 int64 IDs, stride 2 · median ns/lookup | Ordinary nullable | Immediate coalesce | Raw |
| --- | ---: | ---: | ---: |
| Hash hit | 20.61 | 6.98 | 7.63 |
| Hash interior miss | 15.59 | 12.92 | 13.18 |
| Hash outside miss | 13.46 | 10.83 | 11.15 |
| Direct hit | 14.00 | 1.22 | 1.45 |
| Direct interior miss | 3.69 | 1.22 | 1.45 |
| Direct outside miss | 3.90 | 1.44 | 1.66 |

The separate allocation run observed zero allocations and frees on every immediate
hit and miss, across all three widths and both batch sizes and strides. Ordinary
nullable hits still requested 32 bytes and freed the allocation once per lookup.
See `coalesced-time.csv` and `coalesced-heap.csv` for the individual samples.
The allocation census uses a scalar fallback. Any work performed by a caller's
fallback belongs to the miss path.
