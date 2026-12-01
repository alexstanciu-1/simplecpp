> Historical prototype results. The [current selector example](../README.md) contains the supported commands.

# TravelFuse Hotel selector fixture

The Hotels save path in App.patch.php intersects the caller’s selector with the model entity. This fixture starts with the explicit string fragments that Hotel.patch.php adds in Hotel::GetModelEntity(). It omits the inherited travel__GetModelEntity() and GetTopTrackProps() contributions. Field names, zero-based declaration positions, target types and collection flags come from the 2026-10-10 release PHP type cache. The fixture contains schema metadata only.

Of the 280 distinct literal paths, 257 end at resolvable scalar fields. The remaining 23 comprise five wildcard paths, fifteen bare relationships and three unresolved fields (InCityBreak, Offers.Item.Merch.Board and Offers.Item.Merch.Currency). The fixture maps date/time and file leaves to strings for selector binding. It uses optional handles for singular relationships.

Run with the compiler's PHP on PATH:

```sh
python3 -B compiler/examples/json_selector/hotel/check.py
```

The test prepares the schema and parses and binds four PHP selectors: two fields, the TourOperatorsInstances branch, all explicit supported leaves, and the same wide selection reversed with a duplicate. It checks canonical declaration order, prefix merging and the complete selected field set against an independent multiword mask traversal. Bits use release field ordinals and subplans belong to individual relationship occurrences, so Master and TourOperatorsInstances can select different fields of Hotel. The widest path has six components.

The compiler now accepts the recursive Hotel handle collection. The binding check uses the actual schema. The promoted [writer regression](../../../tests/selector_writer_native.py) also compiles it and checks JSON and row binding on real generated owners. The native timing study below predates this change and uses its own typed C++ model adapter.

## Native Hotel JSON and db_save input study

Run from the JSON-enabled checkout on dev002:

```sh
taskset -c 3 python3 -B compiler/examples/json_selector/hotel/study.py /tmp/hotel-native.csv
```

All five actors operate on the same native field values and relationships. The schema adapter emits one C++ struct per release model, retaining scalar types, pointers for singular relations and vectors for collections. Native pointers also permit a Hotel to refer back to itself. The Simple C++ frontend binds each finite selector against the projected schema; the benchmark emitter consumes its canonical field paths. The benchmark does not require native lowering of the recursive Simple C++ model.

The narrow selector contains Name and Master.Name. The wide selector contains all 257 explicit scalar paths. The 16- and 40-selector catalogs also contain reproducible combinations of complete root branches. All catalogs have the same first two entries. Equivalent subtrees share a plan or specialized walk. Model-wide masks use two 64-bit words and a child-plan index per selected relationship. In the masked actor, JSON and row binding enter the same concrete writer for each of the 27 models. The handwritten reference expands its own per-model traversal over schema field lists with separate save and JSON instantiations. The methods actor pairs one save writer per model with specialized JSON. The template visitor specializes the consumer at compile time. The named actor emits concrete per-field callbacks and specialized walks. These are Hotel adaptations of the five designs.

The create-row consumer receives one row per selected object occurrence with source object ID, root Hotel ID, parent row index, relationship name and list position. Cells point to a specific row and carry the selected field name and typed value. Empty lists carry a length of zero, null singular relationships have an explicit null cell, and omitted fields produce no cell. A nullable native Stars value exercises zero, null and omission. The output contains enough information to group columns and attach related records; the choice of SQL tables, foreign keys and merge rules belongs to the ORM.

The independent oracle checks every JSON value, row and cell in canonical order. Three roots use IDs 317, 83 and 901. The middle root has empty lists and absent singular relations. The outer roots share objects, and each nonempty list repeats its first object at position 2. The wide selection produces 275 rows and 1,151 cells across the three roots. Each catalog must also have byte-identical output across actors and matching checksums for all timed workloads.

Five fresh builds per actor and catalog size rotate execution order. One pinned CPU, one application translation unit, Clang 18 with LLVM at -O3 -g0, libc++, mold, prebuilt runtime archives, warm file cache, no PCH or compiler cache. Build + check includes selector binding, adapter and writer emission, compile, link, executable run and comparison with the oracle. Clang traces come from a separate instrumented compile in the first round; optimizer time is nested in backend time. Each native timing processes 1,800 hotels, with separate samples cycling the catalog, repeating the narrow selector and repeating the wide selector. JSON includes acquisition of the owned output string. Save includes constructing the row and cell buffers in memory. Source bytes below cover the selector writer and plan header. Object and linked text also include the common driver and fixtures.

### dev002 measurements

Medians of five runs. Native times are microseconds per root Hotel. The mixed workload changes with catalog size.

| Selectors | Actor | Mixed save | Narrow save | Wide save | Mixed JSON | Narrow JSON | Wide JSON |
|---:|---|---:|---:|---:|---:|---:|---:|
| 2 | hand | 2.770 | 0.053 | 5.350 | 10.680 | 0.196 | 20.864 |
| 2 | visitor | 2.600 | 0.036 | 5.023 | 10.404 | 0.180 | 20.644 |
| 2 | methods | 2.719 | 0.061 | 5.233 | 10.246 | 0.184 | 20.173 |
| 2 | named | 2.627 | 0.037 | 5.129 | 10.211 | 0.180 | 20.311 |
| 2 | masked | 2.808 | 0.045 | 5.425 | 10.930 | 0.201 | 21.548 |
| 16 | hand | 2.578 | 0.053 | 5.190 | 9.696 | 0.193 | 20.507 |
| 16 | visitor | 2.616 | 0.037 | 5.281 | 9.513 | 0.184 | 20.124 |
| 16 | methods | 2.585 | 0.055 | 5.205 | 9.429 | 0.181 | 20.413 |
| 16 | named | 2.632 | 0.037 | 5.365 | 9.613 | 0.185 | 20.430 |
| 16 | masked | 2.604 | 0.045 | 5.191 | 9.954 | 0.195 | 21.769 |
| 40 | hand | 2.850 | 0.051 | 5.203 | 10.660 | 0.200 | 20.823 |
| 40 | visitor | 2.861 | 0.038 | 5.235 | 10.478 | 0.186 | 20.514 |
| 40 | methods | 2.805 | 0.051 | 5.106 | 10.212 | 0.181 | 19.973 |
| 40 | named | 2.919 | 0.039 | 5.379 | 10.573 | 0.184 | 20.612 |
| 40 | masked | 2.887 | 0.044 | 5.254 | 11.085 | 0.202 | 21.425 |

| Selectors | Actor | Selector C++ bytes | Object text KiB | Linked text KiB | Clang s | mold via driver s | Build + check s |
|---:|---|---:|---:|---:|---:|---:|---:|
| 2 | hand | 4,802 | 75.9 | 529.0 | 2.701 | 0.033 | 2.905 |
| 2 | visitor | 20,477 | 80.5 | 533.6 | 2.512 | 0.033 | 2.718 |
| 2 | methods | 45,276 | 73.3 | 526.5 | 2.557 | 0.032 | 2.765 |
| 2 | named | 86,760 | 80.3 | 533.4 | 2.679 | 0.032 | 2.890 |
| 2 | masked | 25,709 | 60.7 | 513.9 | 2.362 | 0.031 | 2.564 |
| 16 | hand | 6,427 | 75.9 | 529.0 | 2.687 | 0.032 | 2.967 |
| 16 | visitor | 48,871 | 153.4 | 606.6 | 3.164 | 0.032 | 3.443 |
| 16 | methods | 74,714 | 99.4 | 552.6 | 2.873 | 0.032 | 3.161 |
| 16 | named | 131,795 | 153.5 | 606.6 | 3.281 | 0.033 | 3.568 |
| 16 | masked | 27,334 | 60.7 | 513.9 | 2.364 | 0.032 | 2.645 |
| 40 | hand | 9,532 | 75.9 | 529.1 | 2.712 | 0.032 | 3.154 |
| 40 | visitor | 106,150 | 303.3 | 756.4 | 4.776 | 0.032 | 5.204 |
| 40 | methods | 134,090 | 151.2 | 604.4 | 3.421 | 0.032 | 3.857 |
| 40 | named | 222,241 | 302.8 | 755.9 | 4.695 | 0.032 | 5.134 |
| 40 | masked | 30,439 | 60.8 | 513.9 | 2.354 | 0.032 | 2.792 |

[Individual samples and compiler traces](dev002-native.csv).
