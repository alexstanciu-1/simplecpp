> Historical prototype results. The [current selector example](../../../README.md) contains the supported commands.

# Scaling invoice selectors

The nested catalogs contain 2, 16 and 40 canonical selectors. All include the required invoice number and customer name. The full catalog uses all eight subsets of IssueDate, DueDate and TaxRate, crossed with five item choices: omit Items, Description alone, Description with Quantity, Description with UnitPrice, or all three. The same narrow and wide selectors appear first at every size. Other combinations use a fixed shuffled order.

Every binary supports both JSON and create-row binding for every selector in its catalog. The generated prototypes bind their selectors against the OpenM3 class definitions with one schema preparation per build. The handwritten C++ reference shares one binding loop and one encoder across all selections, using two runtime masks. It uses the same generated model/storage classes, stable slots, row buffers, JSON runtime and test driver. It consumes a small plan table directly. The per-model variant uses one save method per model and a specialized direct JSON encoder per selection. The template and concrete variants specialize both operations.

From a JSON-enabled Simple C++ checkout on dev002, use the OpenM3 input export documented in the parent directory:

```sh
taskset -c 3 python3 -B compiler/examples/json_selector/invoice/model_save/scale/study.py \
    "$INPUTS" --sizes 2 16 40 --trials 5 --output /tmp/invoice-scale.json
```

Five clean builds per cell in the current comparison rotate implementation order. One job, one native application translation unit, Clang 18, C++23, libc++, -O3 -g0, mold, warm file cache, no PCH or compiler cache, prebuilt runtime archives. Build wall time includes source generation and selector preparation, Simple C++ lowering, native compile, link, and the executable correctness check. Separate instrumented compiles provide Clang frontend and LLVM backend time; LLVM optimizer time is nested within backend time. Size measurements cover the generated selector header (including its dispatch), all emitted C++ including model units/headers, executable instructions in the application object, and linked executable text. Emitted byte counts exclude fixed handwritten/support headers. The reference's own implementation lives in hand.hpp.

Each timed sample processes 240,000 invoices (three invoices per batch) and either cycles uniformly through the catalog or repeats the fixed narrow/wide selector. The mixed workload composition changes with catalog size. Use the fixed-width measurements for a cross-size runtime comparison. JSON includes acquiring the owned string; database measurements cover filling row buffers. The graph includes duplicated and shared item occurrences, stale source owner IDs, an empty invoice, nullable and zero quantities, and dates that differ across invoices. All selectors' JSON and row outputs are compared to independent expected values and checked for byte identity across implementations.

## Five-way comparison on dev002

The fifth actor generates one concrete writer for Invoice and one for InvoiceItem. Both JSON and save call those same two bodies. Each selector contributes a pair of field masks. Each selected child occurrence receives its current invoice ID. The handwritten C++ serves as a performance reference.

Medians from five freshly built binaries per cell. Runtime cycles through the catalog. Save measures create-row binding in memory. Clang includes LLVM optimization. Build includes generation through link with mold and output verification. [All 75 samples, including fixed narrow and wide workloads and compiler traces](dev002-five.csv).

| Selectors | Implementation | Save ns/invoice | JSON ns/invoice | Selector C++ bytes | All emitted bytes | Object text KiB | Linked text KiB | Clang s | Build s |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 2 | hand | 148.9 | 872.7 | 273 | 91,231 | 11.82 | 465.12 | 1.276 | 1.389 |
| 2 | visitor | 159.8 | 876.6 | 5,589 | 96,547 | 13.22 | 466.59 | 1.263 | 1.447 |
| 2 | methods | 155.5 | 871.8 | 2,309 | 97,035 | 12.39 | 465.73 | 1.227 | 1.404 |
| 2 | named | 156.0 | 870.0 | 6,411 | 97,369 | 14.73 | 468.10 | 1.284 | 1.473 |
| 2 | masked | 155.2 | 881.8 | 3,157 | 94,115 | 12.27 | 465.60 | 1.281 | 1.463 |
| 16 | hand | 136.7 | 722.7 | 377 | 91,335 | 11.82 | 465.12 | 1.279 | 1.392 |
| 16 | visitor | 139.6 | 717.8 | 37,629 | 128,587 | 28.24 | 482.04 | 1.620 | 1.809 |
| 16 | methods | 141.8 | 738.7 | 13,721 | 108,447 | 19.12 | 472.68 | 1.354 | 1.543 |
| 16 | named | 140.8 | 725.2 | 23,722 | 114,680 | 25.31 | 479.04 | 1.409 | 1.594 |
| 16 | masked | 141.2 | 741.4 | 3,261 | 94,219 | 12.26 | 465.59 | 1.362 | 1.545 |
| 40 | hand | 144.9 | 799.7 | 553 | 91,511 | 11.86 | 465.17 | 1.278 | 1.388 |
| 40 | visitor | 154.3 | 817.9 | 97,862 | 188,820 | 61.52 | 516.20 | 2.269 | 2.460 |
| 40 | methods | 149.2 | 818.4 | 35,601 | 130,327 | 33.37 | 487.35 | 1.491 | 1.685 |
| 40 | named | 148.7 | 819.4 | 58,060 | 149,018 | 52.55 | 506.98 | 1.676 | 1.867 |
| 40 | masked | 147.9 | 821.3 | 3,437 | 94,395 | 12.29 | 465.62 | 1.289 | 1.481 |

## Earlier four-way comparison on dev002

Medians across four runs. Source sizes are bytes; native sizes below are KiB. Raw run data is in [dev002.csv](dev002.csv). Times in the CSV are seconds for wall-clock build stages, milliseconds for Clang traces, and nanoseconds per invoice for runtime.

| Selectors | Implementation | Selector C++ bytes | All emitted C++ bytes | Object text KiB | Linked text KiB | Clang s | Build + check s | Mixed save ns | Mixed JSON ns |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|
| 2 | hand | 273 | 91,231 | 11.8 | 465.1 | 1.285 | 1.397 | 151.1 | 895.7 |
| 2 | methods | 2,309 | 97,035 | 12.4 | 465.7 | 1.280 | 1.473 | 158.9 | 892.5 |
| 2 | named | 6,411 | 97,369 | 14.7 | 468.1 | 1.291 | 1.480 | 154.9 | 859.7 |
| 2 | visitor | 5,589 | 96,547 | 13.2 | 466.6 | 1.312 | 1.499 | 159.5 | 890.6 |
| 16 | hand | 377 | 91,335 | 11.8 | 465.1 | 1.299 | 1.411 | 137.9 | 729.1 |
| 16 | methods | 13,721 | 108,447 | 19.1 | 472.7 | 1.352 | 1.543 | 140.4 | 735.0 |
| 16 | named | 23,722 | 114,680 | 25.3 | 479.0 | 1.402 | 1.589 | 140.8 | 734.5 |
| 16 | visitor | 37,629 | 128,587 | 28.2 | 482.0 | 1.613 | 1.799 | 141.4 | 713.5 |
| 40 | hand | 553 | 91,511 | 11.9 | 465.2 | 1.279 | 1.391 | 146.3 | 820.5 |
| 40 | methods | 35,601 | 130,327 | 33.4 | 487.4 | 1.498 | 1.692 | 149.6 | 819.2 |
| 40 | named | 58,060 | 149,018 | 52.5 | 507.0 | 1.686 | 1.874 | 148.9 | 810.9 |
| 40 | visitor | 97,862 | 188,820 | 61.5 | 516.2 | 2.277 | 2.468 | 154.3 | 810.0 |

At 40 selectors the named implementation compiled 26% faster than the template implementation and 13% slower than per-model save methods paired with direct generated JSON. Its 58,060 bytes of selector-specific source generated one ordinary named walk for each selector and consumer. The handwritten selector header was 553 bytes plus a fixed 2,267-byte handwritten implementation. Object code also includes common application and fixture code. Selector metadata, machine instructions and runtime-library code have different sizes.
