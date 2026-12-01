> Historical prototype results. The [current selector example](../../../README.md) contains the supported commands.

# Wildcard invoice traversal at larger volumes

The fixture adds currency, billing email, payment terms, paid status, carrier, SKU and warehouse. Each of the 256 invoices owns distinct item objects. Every sixteenth invoice has no items, every third invoice has a null delivery note, and every item has a live weak Owner back-reference. The two data sets have 1,920 and 15,360 items respectively.

The experiment accepts InvoiceData::{Id}, InvoiceData::{*} and InvoiceData::{**} in the fixture selector files. Its expansion step enumerates the fixture's public fields in declaration order. The single star visits public root scalars, skips collections and emits only begin/end object for a present singular relation, or null for an absent one. The double star descends through eligible strong relations and collections. Both omit private fields and weak references. A recursive strong model path requires an explicit finite selector in this prototype. The fixture supplies shallow reference boundaries directly, since the current production selector writer requires a scalar leaf. The compiler binds the explicit paths for Id and the double star. Wildcard syntax remains experimental.

Reflection is opt-in through the existing Simple C++ `data class` and `data struct` declarations. The schema exporter uses the prepared AST and the record's data marker. For each enabled model it emits a `Reflection<Model>` specialization containing the public property descriptors in declaration order. The reflected weak Owner is excluded when selecting wildcard paths. The executable checks descriptor address identity across two translation units, and a separate schema probe checks both opt-in and both ordinary declaration forms.

The current reflected prototype lowers Id, the single star and the double star to values of the same Plan type. Each of the three reachable invoice models has one masked walk. A shallow present relation uses an empty child plan. `JsonConsumer` owns the encoder callbacks and the encoding entry point. The separate historical experiments measured selector-specific functions.

Both external baselines project the source graph and encode the result inside the timer. The private implementation field is specific to the C++ fixture. All three representations carry a live, omitted weak owner. Inputs, parsing and output transfer are outside the timed interval. All output is compact ASCII JSON. For Node the measured result is a JS string and its length equals the UTF-8 byte count for these inputs.

Run on a qualified dev002 checkout with the dependencies described in the parent README:

```sh
taskset -c 3 python3 -B compiler/examples/json_selector/invoice/consumer/volume/study.py /tmp/invoice-volume.csv
```

The runner compares all 256 documents against independently constructed compact JSON for each selector and width, before timing. Each median covers seven rotated rounds after three warm-up passes per process. MB/s uses actual output bytes, excluding benchmark line separators, divided by elapsed seconds and 1,000,000.

| Median output MB/s | Id · 8 | Id · 64 | `*` · 8 | `*` · 64 | `**` · 8 | `**` · 64 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Reflected model walk | 94.7 | 96.4 | 417.4 | 419.9 | 456.4 | 482.2 |
| Previous model-mask walk | 95.2 | 95.7 | 426.3 | 426.1 | 451.9 | 470.1 |
| Handwritten C++ | 98.7 | 100.3 | 452.0 | 453.0 | 474.2 | 491.1 |
| Node 22.23.4 | 59.3 | 64.6 | 371.6 | 363.6 | 397.4 | 695.8 |
| PHP 8.5.12 | 87.3 | 90.0 | 371.9 | 361.5 | 456.2 | 514.1 |

The historical masked baseline uses the same data model and JSON adapter in the same run. See dev002-reflection.csv for raw samples and generated/ for the model descriptors and current walker. The earlier experiments are recorded separately in dev002-wildcard.csv and dev002.csv.

## Compile-time ORM attributes

The invoice fixture declares its mappings with full-line attributes. The sample front end reads registrations from orm/definitions.phs, preserves source line numbers while stripping attributes, and binds applications to the prepared data model or public property on the following declaration line. This prototype accepts named string, integer and boolean constants. It emits immutable typed attribute values and attaches them to the shared reflection descriptors. The production compiler continues to parse the underlying model and prepare the explicit item selector.

Each reflected field also has a generated named reference. For example, `reflect<Invoice>().property_Items` directly aliases the canonical descriptor used by the walker. `property_Items.attributes.get<attributes::ORM_has_many>()` inspects the attached types during ORM setup. The sample ORM uses those mappings to prepare a SQLite insert and its bind positions once. Item callbacks then bind directly by slot. Closing an item executes one insert, even when two selected fields were visited. The demo supports the selected invoice item shape and one default mapping.

Run the end-to-end verification on the qualified host with SQLite development headers and library installed:

```sh
python3 -B compiler/examples/json_selector/invoice/consumer/volume/orm/verify.py
```

The check reads typed attributes on a data struct, rejects invalid uses, compiles the annotated invoice, and verifies persisted SQLite rows for invoices 101, 202 and 303. Invoice 202 has no items. An item shared by 101 and 303 produces a separate row with each parent's invoice ID.
