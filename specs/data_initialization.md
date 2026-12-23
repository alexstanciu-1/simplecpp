# Typed data initialization

Doc Status: normative

## Construction targets

A data initializer requires a known construction target. An ordered list supplies positional entries. A keyed initializer supplies key/value pairs. Type checking applies to each entry and recursively uses the declared target at nested construction sites. A keyed input is evaluated in source order, with the key and its conversion completed before its value. Duplicate detection for a materialized hash input happens after input evaluation. A failed construction cannot publish a partial destination.

Record construction follows declared fields, constructor inputs and defaults. Readonly stored values retain their initialization and subsequent mutation restrictions. Empty notation and nested literals require admission for their destination type. Mixed and dynamic have distinct storage and do not acquire an implicit cross-family conversion through nesting.

See [keyed local initialization](../compiler/docs/keyed_initialization.md), [list initialization](../compiler/docs/list_initialization.md), and [compact records](compact_layout_types.md) for the admitted operations.

## Named construction of data records

A `data class` or `data struct` accepts a keyed literal wherever preparation supplies that record as the destination type. Literal keys name constructor inputs. Their values retain their source types and can themselves receive a record or collection type from the corresponding input.

```php
data struct Packet {
    public vector<int> $data;
    public int $version = 1;
}

$packet Packet = ["data" => $items];
$other Packet = {version: 2, data: $items};
```

An authored constructor supplies the parameter names, types, visibility and defaults, including when inherited. Its body runs once. Otherwise the compiler derives a named signature from public instance fields in declaration order, starting with the data base's inputs. Each omitted input uses its field's declared or ordinary type default. A readonly field without a declared default, an enum without a case default, a required owner, or an embedded record that requires constructor inputs must be supplied. Inline fixed arrays cannot be passed as generated constructor inputs. A non-data base requires an authored constructor for data initialization.

The ordinary named-call binder diagnoses unknown, duplicate and missing required inputs. Keys must be literal names. Explicit values evaluate once in written order, even when it differs from parameter order. Construction completes before the destination changes. A generated field signature admits keyed initialization only. Ordinary class ownership and struct value semantics apply to the result.

## Native codec adapters for field-derived signatures

Generated native reflection schemas are disabled for every emitter. An explicit `"reflection": true` in a module manifest is a build error. Named construction and source-level typed JSON codecs remain available.


The internal JSON bridge uses the structural pull reader and a synchronous byte sink. The codec supplies typed value decoding and encoding, including format-specific validation. For a vector field, the schema publishes its count, checked element read and typed append operations. The JSON adapter borrows the vector on output, writes its elements in order, and delegates element encoding to the codec. On input it appends decoded elements to a private vector and moves the completed value into the record constructor. A failed element read abandons the private input, preserving the previous destination. This native adapter applies to field-derived signatures. With the JSON module selected, source code can pass a field-derived data struct or class to `json_encode`. Preparation checks each public input field, including inherited inputs, against the active JSON encoders. For a vector it checks the element type. An unsupported field produces a diagnostic naming the record and field. The compiler emits an ordinary const `encode(Encoder&)` method for each reachable record. It borrows fields, reads vector elements in order, and passes nested records to the same encoder. The JSON wrapper returns the ordinary `result<string>`. An absent owner encodes as JSON null. The same field signature and factory serve `json_decode_as<Packet>($text)`. The explicit type argument selects the destination during preparation. Preparation selects a concrete `decode(Decoder&)` field loop for each reachable record. It calls the nested record’s decoder on the same cursor, stages field values, applies defaults, and moves the values to the factory. Closing the root validates the complete document before constructing the root. A nested record can finish construction before a later document error. Authored constructor mappings remain open.

### Explicit boxed export

An explicit `(mixed)$packet` or `(dynamic)$packet` exports a field-derived data
struct in declaration order. The cast evaluates its operand once and reads the
current field values. Scalar leaves require both a structural write and a boxing
factory in the selected family. A vector field accepts scalar leaves or by-value field-derived data structs. Each field is stored under its declared name and each vector becomes a
fresh packed list. An embedded by-value field-derived data struct becomes a
fresh keyed child in the same family, with its own declaration order and
independent scalar and vector snapshots. Publication follows completion of the
whole record. A cast of a vector of these structs uses the same element walk as a
vector field. It visits each checked slot by const reference and builds a fresh
keyed child for each element, in vector order.

Both destinations consume the same generated `encode(Encoder&) const` field
walk as JSON. Boxed export requires only the application runtime. Implicit record
export, authored constructor mappings, and shared owners remain
outside this cast contract.

## Construction of a typed destination

Where a declaration permits omission, construct a live default before the
next statement. Ordinary numbers start at zero, booleans at false, strings
empty and the singleton null at null. A nullable starts absent, an explicit
shared, weak or unique handle starts empty, and a vector or hash starts
empty without constructing an element. Fixed arrays initialize their live
elements. Inline records use the accessible zero-input constructor or
member defaults. Existing enum case, result protocol, mixed, dynamic,
borrow, resource, module and program-lifetime initializer restrictions
remain in force. A foreign default requires a published operation.

A required shared class local or an inline record local requiring arguments
can instead await assignment. No read, reference, capture or escape is valid
until initialization succeeds on every incoming normal path. An ordinary
constructor may initialize an inline member requiring arguments by direct
assignment to the current receiver. Every normal completion must establish
all required fields. Only the successful write establishes liveness. A
default-constructible field is already live before the constructor body,
so a subsequent assignment is replacement and preserves observable effects.

Evaluate supplied arguments once in source order. On failure, destroy
completed subobjects in reverse completion order, release temporary storage
and propagate the failure. Never run the incomplete object's destructor.
Empty and absent values are live. Deferred storage has no live payload.
These rules apply across syntax flavors wherever the declaration form exists.

### Destination lifetime

Reserving storage for a deferred local, required field, snapshot, return
destination or fresh binding must have no observable construction, failure,
ownership or destruction effects. Construct directly from the selected input.
A copy or move into fresh storage must not require a default or an assignment.
This applies equally to fields supplied by native modules. A failed producer
leaves fresh storage inactive. An existing destination retains its replacement
contract. Crossing a call boundary must preserve the order of effects.

Track completion independently of reservation. Destroy only completed values.
A move can leave a live source requiring destruction. Relocation also ends
the source lifetime. Neither implies permission to assign to a live value.
