> Historical prototype results. The [current selector example](../../README.md) contains the supported commands.

# Hotel selector width on dev002

This benchmark varies the number of selected scalar leaves while keeping the compiled model, catalog and executable fixed. The release's PHP type descriptors provide all 115 Hotel properties, all 78 City properties and all 826 declared properties across the 27 models reached by the earlier Hotel fixture. The 48 additional referenced classes outside those models are handle targets with opaque payloads. Strings represent file and datetime leaves. Stars uses a nullable integer. The cached property order, field names, scalar kinds and relationship cardinalities are recorded in [fields.tsv](fields.tsv).

The catalog contains 15 timed selections and the earlier 257-leaf Hotel selection. The emitted Hotel writer has 76 field-selection sites and City's has 43. The handwritten C++ reference uses the same native objects, JSON encoder, row value ownership, row buffers and rollback contract. Its field accesses are specialized for the requested width at compile time. The source lists in [study.py](study.py) give the exact progressively inclusive selections. The three shapes select Hotel fields directly, City fields through one singular relation, or Hotel fields on each of three related Hotels. The related list deliberately repeats an object. Relationship names do not count as scalar leaves.

The current driver runs the five-way comparison below. Run in a JSON-enabled checkout with the toolchain on PATH.

```sh
taskset -c 3 python3 -B compiler/examples/json_selector/hotel/width/study.py /tmp/width.csv
```

One C++23 translation unit built with dev002 Clang 18, libc++, -O3 -g0 and mold. Each case first checks byte-equal JSON and equal row, cell and sequence data (including field names, values, positions and parent/root links) for absent/empty and populated relations. Timings use populated relations. Each sample processes 18,000 root Hotels after warm-up, reuses batch capacity, acquires the owned JSON string, and excludes setup, validation, database I/O and optional external identity lookup. Nine rounds rotate case order and alternate implementations. Measurements are paired in the [raw samples](dev002.csv).

Median nanoseconds per root Hotel. A 40-field list selection emits 120 scalar values per root.

| Shape | Selected fields | Mask rows | Hand rows | Mask JSON | Hand JSON |
|---|---:|---:|---:|---:|---:|
| root | 1 | 25.3 | 15.1 | 107.2 | 96.6 |
| root | 5 | 63.8 | 53.6 | 276.9 | 256.1 |
| root | 10 | 117.0 | 107.9 | 454.2 | 439.0 |
| root | 20 | 216.9 | 203.7 | 1,139.3 | 1,089.1 |
| root | 40 | 438.0 | 423.3 | 1,879.9 | 1,823.3 |
| city | 1 | 34.7 | 26.3 | 146.4 | 128.6 |
| city | 5 | 75.4 | 68.7 | 333.1 | 303.4 |
| city | 10 | 126.0 | 110.6 | 502.6 | 475.9 |
| city | 20 | 225.4 | 207.0 | 820.3 | 794.9 |
| city | 40 | 422.2 | 406.3 | 1,411.8 | 1,373.1 |
| items | 1 | 86.8 | 53.1 | 322.5 | 283.8 |
| items | 5 | 205.9 | 178.6 | 771.8 | 706.6 |
| items | 10 | 403.3 | 347.6 | 1,290.3 | 1,230.5 |
| items | 20 | 727.7 | 640.8 | 3,336.6 | 3,184.9 |
| items | 40 | 1,482.3 | 1,288.1 | 5,458.3 | 5,265.0 |

## Five implementations on the same model

The rerun includes the per-model save writer paired with specialized JSON, the template visitor and the concrete named callbacks. It uses the original Hotel experiment's writer emitter for these three approaches, adapting field reads and sinks to the compiled models and the promoted owned-row format. The compiler binds the same 16 selectors for every generated variant. All five share the native JSON runtime, row buffers and exception rollback contract. The handwritten C++ is specialized to the selected width. The per-model save implementation tests two 64-bit mask words and looks up a child plan for a selected relation. The promoted writer uses its generated mask and child-plan representation.

Before timing, every implementation produced byte-identical JSON and equal rows, scalar cells and sequence records for all 15 cases on both empty/absent and populated relations. The additional 257-leaf catalog control also matched on the populated graph. Timings are medians across ten rounds with rotating implementation order on dev002 CPU 3. Each sample covers 18,000 root hotels. The full model, catalog and executable stay fixed across the timings. Raw data: [1,500 samples](dev002-five.csv).

### Rows · ns per root Hotel

| Projection | Leaves | Handwritten | Mask-driven | Per-model save / specialized JSON | Template visitor | Named callbacks |
|---|---:|---:|---:|---:|---:|---:|
| root | 1 | 15.2 | 25.0 | 25.7 | 15.7 | 15.8 |
| root | 5 | 54.0 | 64.2 | 67.1 | 62.3 | 62.3 |
| root | 10 | 108.4 | 118.8 | 127.1 | 127.8 | 126.9 |
| root | 20 | 204.8 | 218.8 | 232.5 | 237.8 | 238.1 |
| root | 40 | 424.6 | 441.3 | 475.1 | 494.2 | 494.8 |
| city | 1 | 24.3 | 35.0 | 38.8 | 18.5 | 18.7 |
| city | 5 | 65.6 | 76.3 | 80.3 | 62.9 | 63.2 |
| city | 10 | 108.9 | 126.8 | 135.1 | 117.5 | 117.5 |
| city | 20 | 202.7 | 226.8 | 235.9 | 233.4 | 234.5 |
| city | 40 | 403.3 | 422.5 | 467.3 | 446.3 | 444.6 |
| items | 1 | 53.4 | 85.1 | 89.2 | 64.7 | 64.7 |
| items | 5 | 178.9 | 205.8 | 228.1 | 202.5 | 202.6 |
| items | 10 | 349.6 | 405.6 | 431.0 | 371.0 | 373.1 |
| items | 20 | 648.0 | 731.9 | 766.6 | 700.6 | 702.0 |
| items | 40 | 1,318.4 | 1,517.9 | 1,554.2 | 1,440.5 | 1,442.5 |

### Json · ns per root Hotel

| Projection | Leaves | Handwritten | Mask-driven | Per-model save / specialized JSON | Template visitor | Named callbacks |
|---|---:|---:|---:|---:|---:|---:|
| root | 1 | 101.1 | 114.4 | 104.8 | 104.8 | 106.4 |
| root | 5 | 280.5 | 281.7 | 270.2 | 265.8 | 268.8 |
| root | 10 | 458.9 | 472.4 | 467.1 | 451.4 | 452.9 |
| root | 20 | 1,136.0 | 1,177.5 | 1,140.8 | 1,140.1 | 1,151.8 |
| root | 40 | 1,896.0 | 1,941.1 | 1,905.8 | 1,889.4 | 1,896.4 |
| city | 1 | 134.3 | 148.7 | 138.0 | 142.1 | 138.1 |
| city | 5 | 324.1 | 338.0 | 323.7 | 321.3 | 323.3 |
| city | 10 | 545.6 | 514.4 | 498.9 | 493.8 | 496.6 |
| city | 20 | 864.8 | 844.9 | 824.9 | 834.2 | 832.6 |
| city | 40 | 1,480.5 | 1,458.8 | 1,449.5 | 1,449.4 | 1,453.4 |
| items | 1 | 324.3 | 336.8 | 306.5 | 307.7 | 310.5 |
| items | 5 | 756.7 | 784.9 | 746.0 | 736.0 | 738.9 |
| items | 10 | 1,278.8 | 1,311.6 | 1,281.6 | 1,276.7 | 1,274.1 |
| items | 20 | 3,264.3 | 3,383.2 | 3,327.9 | 3,324.2 | 3,353.6 |
| items | 40 | 5,488.3 | 5,630.2 | 5,513.9 | 5,471.0 | 5,466.1 |
