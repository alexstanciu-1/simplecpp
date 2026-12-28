# Runtime 2 nominal JSON text records

Doc Status: planning

The opt-in v4 staged launcher can qualify PHP `json_decode_as<Row>(text)`
when its project selects both `runtime::json` and `runtime::json-structural`.
The companion has its own verified archive and matching collection generation.
A project selecting only `runtime::json` can still use the already published
scalar and boxed roles. Preserving existing JSON-only project manifests is an
Alpha activation requirement.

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
selected JSON package, and warm recovery after a stale companion pin.
