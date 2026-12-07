# Native selector writers

A writer catalog binds a set of PHP-flavor selector expressions to one root record in a prepared Simple C++ model. Each selector file contains a return statement, for example `return InvoiceData::{Number, Items.{Description, Quantity}};`. A caller chooses a catalog entry at runtime. Field access and traversal use the compiled model layout.

Doc Status: normative

## Building a catalog

```sh
php compiler/main.php selector-writer project path/to/module.json \
    build/clang/native-layout/facts.json invoice narrow.phs full.phs --bundle=path/to/generated > invoice_writer.hpp
```

For a single model source, replace `project path/to/module.json` with its flavor and file path, for example `php model.phs`. Use the same target facts and model revision for the catalog and native application. Build the model first and pass its generated output directory with `--bundle`. Add that directory to the C++ include path. The catalog includes the published layout for each reached model using its manifest path. Include any source-private model definitions before the catalog. For consumers that already supply all complete model declarations, the bundle argument is optional. The build requires the JSON-enabled runtime headers. JSON consumers link the JSON and core runtime libraries.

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

## Visiting reflected models

Ordinary builds skip reflection attribute binding and native field schemas by default. The `reflection` and `selector-writer` commands explicitly request metadata for their outputs. Native code that calls the generic field visitor can request the tuple schema with `"reflection": true` in the entry module manifest.

Generate a module view by supplying a module identifier and an optional attribute group to the reflection command.

```sh
php compiler/main.php reflection project path/to/module.json \
    build/clang/native-layout/facts.json billing orm > billing_orm.hpp
```

With the default application namespace, call `App::metadata::module_billing::group_orm::visit(consumer)`. Omit the final group argument to generate `module_billing::all::visit(consumer)`. Each module identifier names one schema in its C++ namespace. Views of that schema share descriptor identity across translation units. Two different schemas in the same namespace need different module identifiers.

Implement `App::selected::metadata_visitor`. A visit calls `begin_model(model, attributes)`, then `member(schema_property, attributes)` for each included public property, then `end_model()`. The compiler matches the first component of a registered attribute name exactly. A model qualifies if it or a visible property matches. Each callback receives just its matching attribute payloads. An unused group produces an empty visit. The unfiltered view visits every data model and its public properties. Model order follows qualified source names and property order follows reflection declaration order.

`model.properties` always contains the full public property list. A schema property's `field` points to the same descriptor used during value visitation. Its `target` points to the reflected model for a record, a strong or weak record handle, or the element of a supported record sequence within the module. Other properties have a null target. Consumers can compare a target with `&module_billing::model_of<Model>`. The visit enumerates declarations once, including cyclic relations, without constructing model instances or following relationship edges.

Generated views store constant references to matching descriptors and payloads. All views use one traversal loop. The [invoice consumer](../compiler/examples/json_selector/invoice/db_save/save.cpp) uses discovery during statement setup, then binds each value by its reflected property slot.

### Requiring a unique model

Append `--require-one=orm.entry` to a named module reflection command to publish `module_billing::entry_model` as a constexpr reference to the matching model descriptor. The query checks direct model annotations across the entire module independently of the visitor group. The compiler reports a missing root or the source locations of all conflicting roots before writing any header. Omit the option for libraries that do not require a root. Use the same entry query for all consumers of a named module.

```php
#[reflection.attribute(name: "orm.entry", target: "model")]
data struct ORMEntry {}

#[orm.entry()]
data class Application {}
```

```sh
php compiler/main.php reflection project path/to/module.json \
    build/clang/native-layout/facts.json billing orm --require-one=orm.entry > billing_orm.hpp
```

### JS-flavor attribute syntax

JS-flavor model files use `@name()` for a marker and `@name({key: literal})` for named arguments. Registrations and uses can be in either PHP or JS files in the same module. Both spellings bind the same compile-time metadata.

```js
@reflection.attribute({name: "orm.entry", target: "model"})
data struct Entry {}

@reflection.attribute({name: "orm.column", target: "property"})
data struct Column { name: string; }

@orm.entry()
data class Application {
    @orm.column({name: "application_id"})
    Id: int;
}
```

The reflection, selector and unique-model commands are identical for a mixed-flavor project. Selector catalog input files retain their existing PHP-flavor selector syntax.
