> Historical prototype results. The [current selector example](../../README.md) contains the supported commands.

# Invoice selector consumer experiment

Three generated C++ traversals expose the same synchronous `visit(invoice, selector, consumer)` call. The JSON adapter is compiled separately against visit.hpp. Walkers publish a borrowed property descriptor, occurrence index for each array element, object identity at entry, collection size, typed scalar values and explicit nulls. Callbacks run in declaration order. The experiment uses the existing compiler to bind selector paths. emit.py supplies the invoice-specific schema subset and generates the traversal. It is an example of lowering, outside the production compiler.

* Model emits one mask-driven traversal per participating model.
* Selector emits direct field operations per distinct selected subtree.
* Hybrid uses a model mask at the root and for the delivery note. It chooses the item traversal once at array entry, then uses direct operations for every item.

All modes encode three individual invoices. Their IDs are 317, zero and null. One delivery note is present. The item counts are two, one and zero. The same item occurs twice in the first invoice and once in the second. Its description contains a quote and its quantity is null. The sample covers ASCII, nulls and nesting. Worker concurrency, large arrays, non-ASCII conversion and the ORM are outside this measurement.

## Reproduction

Use a qualified dev002 checkout with the native layout facts and runtime archives under build/clang, the public runtime headers generated, and PHP, Node, Clang/libc++ and mold on the configured toolchain paths. From the repository root run

```sh
taskset -c 3 python3 -B compiler/examples/json_selector/invoice/consumer/study.py /tmp/invoice-consumer-results
```

The runner compares all nine documents byte-for-byte with independently constructed compact JSON before timing and checks the accumulated output length for every timing. Each sample encodes 150,000 invoices after warm-up. Nine rounds rotate actor and shape order. Runtime excludes model construction and process startup. Node measures production of a JS string, with no UTF-8 transfer. All fixtures produce ASCII JSON. PHP and Node each have a mode that projects each invoice inside the measurement and a mode that reuses the already-selected input. Native actors write directly to the existing Simple C++ JSON encoder.

## dev002 results

AMD Ryzen 9 5950X, pinned to CPU 3, Clang 18.1.3, C++23, libc++, -O3, no LTO, mold 2.30.0. Median nanoseconds per invoice, lower is better.

| Actor | Id | Items.Description | Summary |
| --- | ---: | ---: | ---: |
| Model | 98.6 | 184.1 | 345.6 |
| Selector | 97.0 | 179.4 | 338.3 |
| Hybrid | 97.2 | 178.5 | 330.7 |
| Direct handwritten C++ | 93.3 | 175.2 | 326.9 |
| Existing generated JSON writer | 99.2 | 194.6 | 345.3 |
| PHP 8.5.12 project + encode | 125.5 | 253.0 | 396.3 |
| Node 22.23.4 project + stringify | 94.8 | 164.1 | 306.3 |
| PHP encode selected input | 83.7 | 135.1 | 231.1 |
| Node stringify selected input | 98.2 | 155.6 | 291.5 |

Summary selects Number, CustomerName, DeliveryNote.Text and Items.{Description,Quantity}. Across three clean application compilations per actor, median Clang compile times were 1.317 s model, 1.319 s selector, 1.328 s hybrid, 1.001 s direct and 1.268 s existing writer. Median links were 30.7–31.0 ms. Native runtimes were prebuilt. The three neutral variants compile the adapter and driver separately. The direct and existing writers compile a single translation unit. Timings exclude generator execution. See runtime.csv and build.csv for individual samples.
