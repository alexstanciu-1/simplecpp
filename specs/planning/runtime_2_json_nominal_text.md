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
