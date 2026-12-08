# Native selector examples

The [selector contract](../../../specs/selector_writers.md) describes the compiler commands and native API. The invoice [database consumer](invoice/db_save/save.cpp) is a historical example requiring the frozen generated-reflection API. Explicit selectors still support native visitors and row binding. The [JSON example](probe.cpp) covers nominal and projected results.

Run the native acceptance checks on a JSON-enabled build with SQLite installed.

```sh
ctest --preset default -R 'compiler_(reflected_invoice|selector_writer_invoice|json_selector_native)$'
```

The [invoice benchmark](invoice/bench/study.py) compares byte-identical catalog, direct C++, Node and PHP output. On dev002 run `python3 compiler/examples/json_selector/invoice/bench/study.py /tmp/invoice-results.csv` with the default JSON build. Earlier experiment tables are retained as historical measurements.

| Measurement | Handwritten | Selector |
|---|---:|---:|
| JSON encoding, ns/invoice | 281.5 | 288.1 |
| In-memory row binding, ns/invoice | 29.5 | 27.1 |
| Clang compile, median ms | 1118.8 | 1159.8 |
| mold via Clang driver, median ms | 29.8 | 30.0 |
| Compile + link + executable check, median ms | 1150.1 | 1191.4 |
| Clang frontend, separate trace ms | 974.1 | 983.4 |
| LLVM backend, separate trace ms | 179.9 | 198.9 |
| LLVM optimizer inside backend, ms | 122.9 | 140.7 |

Model emission took 115 ms. The standalone selector generator took another 109 ms including PHP startup and preparing the model again. Combined with the median native build and check, these imply roughly 1.27 s direct and 1.42 s with the standalone generator. Trace timings come from separate instrumented compiles. Row binding timings exclude SQL and network latency. The first binder assigned owned strings into a preconstructed parent row and measured 37.7 ns per invoice. The retained implementation constructs the parent row once from the selected fields.
