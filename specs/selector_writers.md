# Native selector writers

A writer catalog binds a set of PHP-flavor selector expressions to one root record in a prepared Simple C++ model. Each selector file contains a return statement, for example `return InvoiceData::{Number, Items.{Description, Quantity}};`. A caller chooses a catalog entry at runtime. Field access and traversal use the compiled model layout.

Doc Status: normative

## Building a catalog

```sh
php compiler/main.php selector-writer project path/to/module.json \
    build/clang/native-layout/facts.json invoice narrow.phs full.phs > invoice_writer.hpp
```

For a single model source, replace `project path/to/module.json` with its flavor and file path, for example `php model.phs`. Use the same target facts and model revision for the catalog and native application. Include the generated catalog after the application's complete model declarations. The build requires the JSON-enabled runtime headers. JSON consumers link the JSON and core runtime libraries.

```cpp
namespace invoice = App::selectors::catalog_invoice;
auto selected = invoice::selection::use_full;
auto json = invoice::encode_selected(value, selected);

App::selected::row_batch batch;
invoice::bind_rows(value, selected, 317, batch);
```

The catalog namespace follows the module's C++ namespace. The common batch and identity types live in `App::selected`. The catalog name and selector file stems name the public bindings. Two catalog files intended to coexist in a module must have distinct catalog names. Each catalog emits one writer for each reached model and one immutable plan for each distinct selected subtree. Different occurrences of the same model can select different fields. Traversal ends at the finite depth of the selection, including for cyclic source graphs.

## Field and row semantics

Preparation resolves public instance fields, including inherited fields. Duplicate paths merge and groups follow declaration order at every level. Supported leaves include strings, booleans, integer and floating-point values, and nullable scalars. Relationships can be inline records, strong record handles or ordered native sequences of supported elements. Select explicit leaves of a record. A sequence keeps its original order, empty sequences are observable, and absent selected handles and nullable scalars produce null.

Row binding appends to a caller-owned batch. Each object occurrence creates a row with its root ID, parent row index, relationship name, collection index and qualified model name. Each scalar contributes an owned value associated with a row and field. Each selected sequence records its length, including zero. A field omitted by the selector produces no entry. For indexed cells and rows the index is zero-based; -1 denotes a singular field or root. A root has parent -1. Parent indices remain valid across appends to the same batch.

Pass an optional `identity_reader` to look up a source object's stable ID during traversal. Its callback receives user context, the model name and a synchronous borrow of the native object. The batch retains the returned optional integer ID. Shared objects encountered twice produce two rows with their respective parent links. The model graph must remain stable during traversal. If traversal or identity resolution throws, all three batch buffers return to their original sizes.

The compiler command exposes this API to generated and handwritten native callers. Ordinary Simple C++ expressions still require a projection consumer. Database schema mapping, merge policy and SQL execution belong to the ORM.

## Verification

The default `compiler_selector_writer_invoice` test builds a two-file model with a custom namespace and checks JSON, root linkage, owned values and rollback. The on-demand `compiler_selector_writer_hotel` test compiles the recursive release-model fixture and checks all 40 selector choices against independently constructed JSON documents, rows, source IDs, cells and sequence lengths. Its large catalog and optimized native compilation make it the extended check.

## Reflection and the consumer interface

Declare reflected models with `data class` or `data struct`. A module can register its own class and property attributes. The generated reflection header exposes named property descriptors and typed attribute values. Generate this standalone header with `php compiler/main.php reflection project path/to/module.json build/clang/native-layout/facts.json`. The catalog includes the same descriptors. A named field reference has stable identity across translation units.

```cpp
namespace catalog = App::selectors::catalog_invoice;
using Invoice = App::scpp_records::InvoiceData;
constexpr auto& items = App::selected::reflect<Invoice>().property_Items;
using Relation = App::selected::attribute<App::scpp_records::ORM_has_many>;
auto relation = items.attributes.get<Relation>();
catalog::visit(invoice, catalog::selection::use_items, consumer);
```

The consumer implements `App::selected::visitor`. Object and sequence boundaries identify each occurrence. Scalar callbacks carry a location with the reflected field and collection index. At the root, the location has a null field and index -1. A singular member supplies its property and index -1. An element supplies its collection property and zero-based index. Each present object and sequence has a matching end event, including an empty sequence. An absent handle produces one absence event. A shared item gets a fresh sequence of events for each occurrence. Object pointers and scalar references are synchronous borrows. Consumers keep the graph stable during the walk and copy values they retain. An exception stops traversal and propagates to the caller. The consumer owns parent context and persistence policy. See the [complete SQLite consumer](../compiler/examples/json_selector/invoice/db_save/save.cpp) and [attribute definitions](../compiler/examples/json_selector/invoice/db_save/definitions.phs).

## Full and selected JSON

`catalog::encode(value)` and `catalog::decode(text)` use the model's published nominal JSON codecs. Request both nominal codecs in the source module when using the full pair. For a compile-time selection, use `catalog::encode<selection>(value)` and `catalog::decode<selection>(text)`. Selected decode returns an owned projection. A missing required selected field rejects the input. Other omitted selected fields stay absent, including fields with source defaults. An explicitly supplied null is distinguishable from omission for nullable fields. Fields outside the selection have no member in the result. A known unselected value must be valid JSON and is skipped without constructing its declared type. At each projected record boundary the reader rejects unknown names and duplicate keys, including duplicates of a known unselected field. Trailing input and malformed skipped values also fail the entire decode. The [native codec example](../compiler/examples/json_selector/probe.cpp) exercises both forms.

`Model::{*}` selects shallow scalars and the presence of singular references, omitting collections. `Model::{**}` traverses strong relationships and collections, skipping weak references. A recursive wildcard on a strong cycle requires an explicit finite path instead.
