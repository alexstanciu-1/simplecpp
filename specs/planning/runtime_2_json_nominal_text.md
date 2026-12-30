# Runtime 2 nominal JSON text records

Doc Status: planning

The opt-in v4 staged launcher qualifies PHP `json_decode_as<Row>(text)`
with the same `runtime::json` manifest selection used by the preview.
The compiler verifies the separately published structural companion and its
collection generation. It records the verified identity or failure with the
incremental inputs. Only an emitted nominal decode adds the companion to the
link, or to an ordinary library's detached dependency closure.
A nominal call reports the companion's validation failure during preparation.
Scalar and boxed callers continue using the ordinary JSON archive when the
companion is missing, damaged, or incompatible. Explicit
`runtime::json-structural` selection remains an eager staged compatibility
control and still requires `runtime::json`.

This slice accepts concrete inline data structs with a generated constructor,
text inputs, and the existing omitted-field policy. A readonly text input with
no default is required. An omitted writable text input takes its declared
default or the ordinary empty text value. JSON null for a text input produces
the preview's ordinary checked type failure. The first slice keeps the observed
nominal source types. Nullable-text JSON readers, nested records and vector
roots need separate admission evidence. The preview rejects
`json_decode_as<vector<Row>>`; its nominal record root may contain a supported
vector field.

The caller supplies separately owned vectors of names, text defaults and
required flags in declaration order. The companion borrows them for a single
synchronous call and returns initialized canonical text inputs through the
existing ordinary `result<vector<string>>` archive contract. Lowering moves
them into the generated Row constructor only after all syntax and schema
validation succeeds. The existing aggregate result owns the completed Row or
the originless parse error. A caller's previous destination remains live on
ordinary failure and during allocation unwind.

The authored indexed reader validates UTF-8 before parsing. It tracks one seen
bit per schema index across 64-bit words. Duplicate decoded names fail before
consuming the following colon and preserve the original key spelling and
opening-quote offset. Unknown names fail after the colon and before examining
the value. The selected native projection API remains separate. It uses its
existing selector plan and distinguishes omission from explicit null according
to the selected projection contract.

Run [the installed qualification](../../runtime_2/qualification/json_document/check_nominal.py)
with a checkout containing the built native preview JSON and core archives. It
compares the detached debug and release applications, checks the boundary
between schema mask words, and verifies allocation rollback, the independently
selected JSON package, and warm recovery from missing, damaged and incompatible companions. It checks
warm relinking to another verified generation and a detached ordinary wrapper.

## Bool and signed int64 fields

The opt-in structural companion adds a distinct
`json_nominal\decode_primitive_fields` export for generated inline data
constructors with text, bool, or exact signed int64 fields. It borrows the
same four ordinary archive inputs and returns the same
`result<vector<string>>` as `decode_fields`. The last input carries the
existing required bit in bit 0 and the field kind in the remaining bits.
Text retains kind 0, bool uses kind 1, and signed int64 uses kind 2. A
text-only nominal caller still selects `decode_fields`. The compiler can
accept the previous one-export companion for text-only records. Older
single-export verifiers need their previous companion generation.

Defaults and missing required fields use declaration order. Duplicate names
still fail in input order. Bool stages the JSON literals as one byte, `0` or `1`.
The signed integer path validates the grammar and signed bounds before
staging the decimal token, normalizing negative zero to `0`. Float,
narrow integer, nullable field and nested schema admission are outside
this slice. Lowering constructs the record after successful validation of
every field and uses the existing checked result and cleanup paths.

The 24-byte staging slot is unchanged. Normalized bool and signed integer
tokens fit inline in the existing 23-byte text capacity. Local counted
probes observed 26 total acquisitions for successful 1-, 19-, and 20-byte
signed tokens, with zero blocks left live in each case. The staged bool
and int64 text currently goes through the consumer's ordinary decimal
parser once for each constructor input, including defaults. Measure the
cost of this reparse and staging traffic during frozen performance
qualification using matched primitive and text record workloads.

The installed qualification matches 112 primitive cases with the native
preview in debug, release, and explicit-companion builds. Cross-unit
allocation fault checks covered owned success, late overflow after text
staging, and short success. All 118 denials left zero live blocks under
ASan, UBSan, and LSan. The previous enclosing value was visible on all
81 denied allocations that reached the protected finally.

## Signed integer and string vector fields

The third installed structural export is json_nominal\decode_sequence_fields.
Only a concrete inline data struct with canonical vector<int> or vector<string>
fields selects it. A readonly vector field with no initializer is required,
and an explicitly empty JSON array satisfies that requirement. An omitted
writable vector defaults to empty. Vector initializers and vector roots remain
outside the preview-backed slice.

The export keeps the same ordered names, scalar defaults and descriptor
vectors. Kind 3 selects signed int64 array elements and kind 4 selects string
array elements. The stage owns a text pool, an int64 pool and a span vector.
Its text pool starts with the scalar declaration slots. The two span words
per declaration index denote a starting element and a length. Absent arrays
use a negative start and zero length. Present empty arrays use a nonnegative
start and zero length. Parsing validates array and element types, signed
bounds, UTF-8 and syntax before publishing the stage.

The separately verified companion owns the exact stage declaration. It uses
ordinary-inline-record-v1 delivery with three existing 16-byte vector owners.
The checked result occupies 64 bytes at alignment 8. The provider pins the
same collections generation used by the consumer. The stage and reader names
are private to the installed selection. Text-only and primitive record
callers still use their original exports and can use their older companions.

Lowering checks the result before constructing an application record.
It reserves each final field vector by the validated count and materializes
it through existing collection operations. Signed elements stay in word
storage throughout. String elements are copied out of the flat provider
pool into the caller's independent vector. Record the added memory traffic
and heap string copies alongside the primitive reparse cost during frozen
performance qualification.

The installed launcher matched 50 native cases each in debug, release,
and explicit-companion builds. Cross-unit fault checks denied 77 allocations
on owned success, 67 on late schema failure, and 25 on explicit empty arrays.
All 169 denials left zero live blocks under ASan, UBSan and LSan. All 128
denials that reached finally preserved the previous row, including its owned
string vector. Earlier companion pins continued serving their supported
schemas. A vector caller recovered on warm repinning to the current archive.
