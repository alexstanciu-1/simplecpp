> Historical prototype results. The [current selector example](../../README.md) contains the supported commands.

# Generated invoice save methods

This experiment consumes the OpenM3 reader's decoded invoice and item definitions and their generated Simple C++ JS classes. It writes temporary model sources. The OpenM3 checkout is read-only. The emitter handles this two-model create graph and retrieves the child type, table names and owner column from the model. The caller supplies allocated invoice IDs. The source field InvoiceItem.InvoiceId is deliberately set to 999 in the test.

Each model receives one ordinary JS-flavor method taking the output vectors by reference, the owner ID, and its local selected-field mask. Invoice also takes the child mask. The masks use model declaration ordinals, and are resolved from the compiler's canonical selector paths before binding a batch. Each visit to an item builds one output row, fills its selected fields, and appends it once. The first implementation used an owning SaveBatch and initialized rows with a data literal. The retained implementation borrows individual vectors and initializes rows directly. The compiler currently defers writable inline struct parameters.

The visitor comparison uses the existing typed selector walker with the same physical row types and vectors. Its object relationship callback begins and ends a single child row. Narrow selects Number, CustomerName and Items.Description. Wide adds IssueDate, DueDate, TaxRate, Items.Quantity and Items.UnitPrice. Both implementations preserve the same row order and can select either width within one executable. Compile-time checks count generated method declarations and definitions for each build. The source includes the existing readonly rule; this experiment measures create-row binding and does not implement merge or edit policy.

## Reproduction

From the Simple C++ root, set OPENM3 to the open_m3_01 checkout, READER to its built model-reader, OPENM3_02 to the checkout containing the invoice database fixture, and INPUTS to a temporary directory. Export inputs once, outside the timed region.

```sh
mkdir -p "$INPUTS"
models="$OPENM3/samples/invoice_project/src/model"
"$READER" compiler/boot.php "$models/invoice.model" "$models/invoice_item.model" > "$INPUTS/models.jsonl"
python3 "$OPENM3/reader/generate.py" "$READER" "$PWD" "$INPUTS" "$models/invoice.model" "$models/invoice_item.model"
python3 -B compiler/examples/json_selector/invoice/model_save/generate.py "$INPUTS" "$INPUTS/inspect"
taskset -c 3 python3 -B compiler/examples/json_selector/invoice/model_save/study.py "$INPUTS" --mysql-fixture "$OPENM3_02/samples/invoice/bench"
```

The SQL proof inserts the two native executables' checked row outputs into temporary MariaDB tables, joins them to their parents, and verifies exact quantities, prices, duplicate occurrences, and ordering. Column defaults distinguish an omitted SQL column from a selected SQL NULL. This measures native row binding separately from the database round trip. The probe uses three invoices and five item occurrences, including a repeated item shared by two invoices, an empty invoice, a zero quantity and a null quantity.

## dev002 measurements

Five fresh application builds per variant and selector configuration, alternating implementation order, first pinned to CPU 4, then independently repeated on CPU 3 because several CPU 4 samples had elevated wall times. One translation unit, Clang 18, C++23, libc++, -O3 -g0, mold, one job, warm filesystem, no PCH or compiler cache, prebuilt runtime archive. Runtime is the median ns per invoice across five samples of 300,000 invoices, with warmed row buffers cleared on every batch. Each pipeline starts with prepared OpenM3 reader output and includes generating the model sources, selector preparation, Simple C++ lowering, Clang compile, mold link and executable row checks. Traces are separate instrumented builds. LLVM optimizer time is included in backend time.

CPU 3 repeat, five-run medians. Each pair is visitor / model methods.

| Selectors compiled | Narrow ns/invoice | Wide ns/invoice | Generation + lowering ms | Clang ms | mold via driver ms | End-to-end ms |
|---|---:|---:|---:|---:|---:|---:|
| Narrow | 104.6 / 104.4 | — | 154 / 153 | 1278 / 1250 | 31 / 31 | 1463 / 1441 |
| Wide | — | 198.5 / 208.6 | 154 / 155 | 1261 / 1229 | 29 / 31 | 1446 / 1415 |
| Both | 96.7 / 100.6 | 197.6 / 201.4 | 225 / 230 | 1255 / 1242 | 30 / 30 | 1510 / 1509 |

For both widths together, separate instrumented Clang builds reported frontend 1145 / 1180 ms and LLVM backend 159 / 142 ms, including optimizer 96 / 87 ms. The CPU 4 combined executable measured 97.8 / 100.4 ns narrow and 198.1 / 198.2 ns wide. The earlier owning-batch version took 150.1 ns narrow and 251.9 ns wide in its combined executable. The two final combined builds provide little evidence for a build-time difference at this scale. Binding cost depends on selector width and generated ownership traffic.

## Concrete named callbacks for save and JSON

The named emitter consumes canonical selections and OpenM3 model fields. It emits ordinary, typed C++ overloads per requested selector and consumer, with shared model-specific callback classes. The save item writer borrows the destination buffer and gets its parent ID from the current invoice writer. Each item occurrence has one row writer. The wide walk calls Description, Quantity and UnitPrice, then finishes that row once. The JSON writer uses the same callback names and writes an array boundary once per relationship, including empty collections. Its sink uses the normal scpp JSON encoder. These synchronous consumers keep the input stable through the walk.

Generate inspectable output and run the study from the same input directory as above:

```sh
python3 -B compiler/examples/json_selector/invoice/model_save/generate.py "$INPUTS" "$INPUTS/named" --named
taskset -c 3 python3 -B compiler/examples/json_selector/invoice/model_save/study.py "$INPUTS" --callbacks --trials 6 --mysql-fixture "$OPENM3_02/samples/invoice/bench"
```

Both widths are present in every measured executable. DB-only and DB-plus-JSON builds are separate. The reference combinations are the typed tag visitor for both consumers, and the per-model save methods paired with direct generated JSON writes. The direct encoder uses the same fields, checked item slots, JSON encoder and result API. The harness checks all three JSON documents against independent expected values and checks byte identity across the implementations. All three save implementations undergo the MariaDB row verification described above. The native times cover binding and encoding separately. JSON timing includes retrieving the owned output string; SQL transmission and server time are excluded. Runs use six clean builds per variant, rotating order, CPU 3, and the same Clang, LLVM, mold and archive setup described above.

| Implementation, both consumers | Narrow save ns | Wide save ns | Narrow JSON ns | Wide JSON ns | Preparation + generation ms | Clang ms | mold ms | Build + checks ms |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Template visitor | 97.6 | 197.3 | 280.1 | 1454.1 | 220 | 1284 | 30 | 1534 |
| Model methods + direct JSON | 101.4 | 201.3 | 285.9 | 1422.0 | 225 | 1233 | 30 | 1496 |
| Concrete named callbacks | 103.6 | 203.6 | 283.5 | 1426.3 | 221 | 1255 | 31 | 1506 |

The DB-only build + check medians were 1481, 1454 and 1451 ms respectively. Adding JSON cost about 55 ms for the named approach. Separate Clang traces for both consumers gave frontend / LLVM backend / optimizer times in ms of 1139 / 190 / 118 (template), 1151 / 162 / 98 (methods + direct), and 1134 / 170 / 103 (named). The optimizer is included in backend time. Object text reported by size was 18897, 16138 and 17491 bytes respectively. Per-phase medians can differ from the median total. The measured graph contained only three invoices and five item occurrences, with both selectors compiled in one application translation unit.
