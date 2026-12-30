# Detached Customer selector qualification

This qualification-only generator consumes the prepared plan for the existing [Customer selection](../../../compiler/examples/json_selector/selection.phs). The generated Simple C++ provider publishes one ordinary `project_customer(const string &$input): result<mixed>` export. The consumer uses the ordinary package call and an owned result. An absent key means the selected field was omitted. False, zero, empty strings, empty objects and empty arrays are present and distinct. The Customer selection has no nullable selected leaves. A known unselected subtree is validated through the cursor without constructing its declared type or retaining a boxed tree.

Use a packed Wide SDK with the pull-reader archive and this compiler's internal selector-plan preparation option. The native comparator is for qualification. Generate `picked.hpp` and `model.cpp` for the unchanged Customer model and selector using `compiler/tests/json_selector_native.php` from the matched native preview, then build `observe.cpp` with the preview's JSON and core archives. Export the native plan with `plan.php` in `native` mode. The same driver uses the installed compiler's prepared collection facts in `projected` mode. The qualification compares those plans byte for byte.

```bash
php8.5 runtime_2/qualification/selector_customer/plan.php \
  "$preview/compiler" "$preview/build/clang/native-layout/facts.json" \
  "$model_project" compiler/examples/json_selector/selection.phs native > "$native_plan"
python3 runtime_2/qualification/selector_customer/check.py \
  "$installed_sdk" "$new_work_dir" "$native_oracle" "$native_plan"
```

`model_project` is an ordinary module containing the example `model.phs` and a JSON runtime dependency. `native_oracle` is the executable built from `observe.cpp`. The recorded native comparator and plan are in `/tmp/scpp-r2-selector-customer.FTVSSQvU`. The runner generates the provider, builds and relocates its publication, removes the model and provider source directories, and builds the consumer in Debug and Release. It tests a damaged archive and warm recovery. LLVM receipts must list the detached archives, and libc must be the consumer's only dynamic dependency.

| Recorded input or artifact | SHA-256 or publication pin |
| --- | --- |
| Unchanged selector | `51ccd9d83d6a0e67f3489164cd191654fba81550c71a793a6619f07390d4b660` |
| Prepared plan, native and installed | `c790628523d1184f7e5f8819f793b3ab0b02ad8082421ba62f1302f890111961` |
| Native comparator's generated `picked.hpp` | `b33e582ac96830e5d389bf7b237e0e57d63bcb328fba33b43ea24c18f96bd1a9` |
| Customer provider publication | `ee25e2da279e8b6f8ad21f9cb33851b6da96ae6c71cbc79375fb614cdee1666e` |
| Customer provider archive | `7b94069096b0f6649c3b9f6141fde98d6777b9a35701c4e4caf9668d4b68bd63` |
| Packed JSON publication | `0a73d4b367bba1bbd3639595f38a6ea2e9a6eeff50931e1b921fb589325120c0` |
| Pull-reader publication | `268ea88fdc77dc619212103ae11cdde5f72037d1db375751850998fd73efd9e7` |
| Document publication | `d8ef2b57d2b434f7b1c05d8de71f64685ba81495b5592c0ad03282b8ccaa0e44` |
| Default fields publication | `991bf6b75ea28c6955e552b028993988051cbfe79dc2f0f0f69669519c0a4227` |

The 27-case native comparison matches selected bytes, checked messages, byte offsets and paths, and destination preservation. The 21 checked failures have an observable provenance difference. The native comparator's generated catalog returns file empty and line zero. The installed pull-reader diagnostic carries `runtime-json-reader/pull_reader.phs` and its checked source line, such as 134 for a wrong type or 187 for a duplicate key. The ordinary archive retains that error owner. Originless exception construction remains restricted to its existing trusted SDK module.

The scratch allocation run exercised 158 denials in a successful two-town projection and 60 in a late element-type failure in each build mode. The in-flight `finally` observed the prior destination 84 and 44 times respectively, and each guarded run ended with zero tracked live blocks. ASan and UBSan ran with LeakSanitizer disabled because this local environment rejects its process inspection. The scratch `allocations.py` and `allocations-final.log` record the separate provider IR instrumentation.

The decode witness uses the existing pull reader for all tokens. It materializes and releases individual skipped strings and number tokens, and uses the boxed decoder to create each empty JSON object before retaining selected members in schema order. Performance and generalized publication are separate qualification work. General selector syntax, typed projection access, visitation and row binding remain outside this witness.

## Selected encode and library generation

The stock publication route remains external project generation followed by `scpp build LIBRARY`. The producer constructs a real Customer with the normal nominal decoder. A local `encode_selected_customer_fixture(const Customer&): result<string>` borrows that model and constructs typed data structs for only the selected fields, in prepared declaration order. The ordinary `json_encode` writer serializes those structures. The qualification publishes the fixture adapter `fixture_encode_customer(const string&): result<string>` with the existing ordinary readonly text and checked text ABI. Attempting to export the local typed helper is a negative test that reports `Unsupported export parameter: encode_selected_customer_fixture`. A public nominal Customer parameter would need a verified record archive contract. This fixture leaves that admission unchanged.

After rebuilding `observe.cpp` with the matched native fixture headers and archives, run the pre-generation qualifier on the stock installed SDK.

```bash
python3 -B runtime_2/qualification/selector_customer/manifest_check.py \
  "$installed_sdk" "$new_work_dir" "$native_oracle" "$native_plan"
```

The three cases cover selected member order despite reordered input, omitted fields with model defaults, false and zero, empty scalar and record vectors, nested Town values in sequence order, nested empty strings, embedded NUL and non-ASCII text. Both modes use detached archives without provider sources. The recorded stock publication is `a92e325a8e00315a6468c6f7c87cac6c31b2a33eded133787018038dc7b2777e`, with primary archive `894591210f1610db8bd7de87ed4a6d4a950cd06891cdf2ff5e5077677fde90a4`.

Append `--manifest-generator` to qualify the ordinary library root hook.
The build host allowlists the qualification executable and supplies the
active SDK's compiler directory. The private generation receipt pins that
executable, the installed compiler and selected SDK inputs, and the declared
author and output bytes. The generated plans match the native reference and
the provider exports the same ordinary checked text and boxed calls.

Unchanged input reuses the generated directory and archive bytes. Same-path
tool and SDK revisions trigger regeneration. A tool that changes SDK metadata
during generation fails before replacing the generated tree or archive
selection. Editing the selector to `Customer::{Id,Codes}` publishes a
distinct plan and consumer output. The rejected `Customer::{Id,Missing}`
edit preserves both warm artifacts. Restoring the original bytes restores
the exact original plan and archive pin. Both detached modes run the 27
decode observations and three encode comparisons.

The original generator mode exports the checked boxed decode and checked text
encode. For the approved typed decode, the separate qualifier supplies
explicit exported names for `CustomerProjection` and its reachable readonly
records. It compares the original native plan, detaches the sources and runs
the Debug and Release clients using the verified projection descriptor.

```bash
python3 -B runtime_2/qualification/selector_customer/projection_check.py \
  "$installed_sdk" "$new_work_dir" "$native_oracle" "$native_plan"
```

See the [nominal projection contract](../../../specs/planning/runtime_2_selector_nominal_publication.md)
for the metadata and the boundary of the checked result publication.

## Nullable shallow invoice projection

The stock invoice qualifier already uses `InvoiceData::{*}` with its [prepared data model and nullable observations](../../../compiler/tests/selector_writer_invoice.py). The LLVM qualification uses the same source declarations, model split and selector to generate a library through the stock external pre-generation route. The generated decoder consumes a literal null only for a selected nullable field. Presence stays separate from the boxed value until the field is inserted into the owned projection. This preserves omitted keys, explicit NULL, present integer zero, empty and counted binary text, and a present but shallowly projected `DeliveryNote` object. The three scalar text fields and nullable integer use the same checked reader as the Customer selection. A known unselected subtree still follows the prior validated skip path.

The native shallow invoice catalog and the installed preparation produced byte-identical plan `d92fc3a2b600008e5fcf6313968a1d56b8a1303a5fffb2f92a5286b0ea18db2d`. The installed ordinary `project_invoice_nullable(const string&): result<mixed>` publication is `27359ffb35d93707578512d759d3f57a9619b2e740abe43125a3edc423e382bf`, with primary archive `76f49409b4643fa2698527a371cdeca53543c9558d6d7657f92dcbb0615a38a5`. Both detached installed modes matched 10 selected outputs and 12 checked messages, offsets and paths, with the prior destination preserved. Checked diagnostics retain the existing pull-reader origin difference described above.

Generate the native `writer.hpp` and `--native-model` bundle for the shallow selection using the same model split as the invoice qualifier. Compile `invoice_observe.cpp` against the generated bundle and the stock native JSON and core archives. Export the native plan with `plan.php` as above using that model and selection, then run:

```bash
python3 -B runtime_2/qualification/selector_customer/invoice_check.py \
  "$installed_sdk" "$new_work_dir" "$native_oracle" "$native_plan"
```

The matched native oracle, normalized plans, ordinary archive and exact compiler overlay of joined `55ebbb744` are in `/tmp/scpp-r2-selector-nullable.XwnNLvAh`. The actual generated Customer nominal return `typed_customer_projection(const string&): result<CustomerSelection0>` still gets `Unsupported export: typed_customer_projection` under stock publication. Nominal typed projection access stays local to the model library pending an ordinary record publication contract that verifies the type identity, active result and cleanup. The nullable witness adds no language or archive admission.

## Compact selector vectors with nullable integer cells

The Grid witness selects `Rows.Value, Rows.Label, Rows.Value`. The built-in
`scpp.selector` emits one row per selected path in declaration order. The
ordinary detached caller observes each counted label and distinguishes an
omitted integer, explicit null, and zero through the readonly `Seen` and
`Value` fields.

Use the same model and selection defined by
[`vector_presence_check.py`](vector_presence_check.py) to generate a native
`grid` selector catalog with selection name `picked`. Follow the
[stock native test's generation and link procedure](../../../compiler/tests/selector_writer_invoice.py)
with `Grid` and `Cell` as the native model exports and
[`vector_presence_observe.cpp`](vector_presence_observe.cpp) as the caller.
The native comparator observes checked messages and projected values.
The installed path retains the pull-reader provenance.

```bash
python3 -B runtime_2/qualification/selector_customer/vector_presence_check.py \
  "$new_work_dir" "$installed_wide_sdk" "$previous_wide_sdk" "$native_oracle"
```

The runner removes the provider sources, verifies the readonly record
closure and the 56-byte compact vector stride, and checks LLVM manifests
and native dependencies in both modes. It compares ten native outcomes
and checks selected encoding order. The counted Linux allocation observer
covers successful vector growth and a late checked failure. At each denied
allocation the `finally` block observes the prior destination, and the
observer requires zero live tracked blocks at exit. The previous installed
reader must reject the new archive. Re-pinned changes to stride, offset,
lifetime, child identity, version and collection generation leave warm
products intact. Rebinding the changed declaration to its new symbol must
also fail against the original archive. Restoring each exact pin must reuse
the retained product and recover the original behavior.
