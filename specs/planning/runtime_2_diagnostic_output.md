# Runtime 2 diagnostic output

Doc Status: planning

The [PHP output contract](../output_v0_2.md#php-diagnostic-output) publishes
`var_dump` through the structural Encoder. The prepared operand carries its
typed shape and any verified collection projections. Runtime 2 implements
that boundary for a checked Result operand as of `10c8cca8c`. The older LLVM
emitter uses a native C++ visitor.

At joined pin `91c200a5e`, the installed `error_result` fixture first stops
at `var_dump`. The native fixture reports two successful integer zero
payloads, then two observations of the same stored `BookingFailure`. Each
failure includes the source class label, counted message and path, and
original line. The four observations call the producer once each. The fixture
reuses the stored value and rethrows the original error after printing.
The installed `record_result_fields` fixture also stops at `var_dump`. Its
seven other CLI outcomes match native when the two dump calls are removed
from a scratch copy. The dump case adds schema-order record fields, a packed
box, nullable text and counted bytes containing NUL.

The current exception owner stores message, file and line in the approved
private root prefix. Its derived membership table identifies types through
stable keys. The static diagnostic fact carries a counted label from the prepared source
declaration and advertises it through an independently checked marker. The
owner and Result value layouts and membership lookup are preserved. The
worker's older-descriptor replay preserved cross-unit typed rethrow identity.
Observing that same derived error without the label raises
`result_error_source_label_missing` before printing the error object.

Use the common prepared Encoder shape and ordinary stdout policy for portable
printing. Keep owned payloads and errors live through their observation.
The exact joined packed SDK passes all 12 unchanged error and record Result
outcomes in Debug and Release, with no application native inputs or forward
adapters. The worker also checked the scalar Result diagnostic without JSON
or packed modules.

On `074cdde44`, direct acyclic data structs and classes use the same
prepared shape and rendering path. The unchanged two-unit witness in the
joined Core SDK passes in Debug and Release without JSON. It covers absent
and present records, inherited field order, shared sibling observations,
counted NUL bytes, single evaluation, and producer cleanup. The worker's
22 allocation denials left zero live blocks.

On `3e562f0b8`, direct scalar and nullable scalar operands work in Core,
including null-only evaluation, integer widths, negative zero and counted
text. Packed boxed roots use the existing visitor, including active
recursive edges and shared sibling observations. The joined Core and packed
SDKs replayed their respective fixtures in Debug and Release. The worker's
68 allocator denials also reported zero outstanding blocks.

On `5ff833e07`, canonical vectors and hashes with scalar values can be
observed directly or through acyclic record fields. The two-unit replay
covers counted text, insertion order after update and reinsertion, nullable
vectors and a producer failure before observation. The worker's separate
ASan/UBSan counted sweep denied 74 allocations with zero outstanding blocks.
`hash<string,int>`, `vector<uint16>` and nullable hashes have installed-only
evidence because the legacy preview LLVM backend rejects those roots during
lowering. On `3f55349ad`, canonical vectors and hashes of acyclic inline
data records borrow their verified element slots and stride. Focused
`vector<Point>`, `hash<Point,string>`, nested projections and a managed
vector with authored cleanup match native preview. Injected output failure
runs caller cleanup without another element destructor. On `90789e082`,
managed hash rows with counted text also have verified forward retirement
and discard.

On `39d4cebab`, canonical vectors and hashes also borrow their verified
shared data-class elements during direct observation. Installed Debug and
Release preserve key order, counted bytes, repeated observations and
exactly-once retirement. The legacy native diagnostic independently
rejects this collection argument even though its storage witness runs.

On `f1568d864`, direct recursive nominal observations in applications use a
borrowed active owner path. A back-edge prints `*RECURSION*`. A sibling
that refers to the same owner is observed independently after leaving the
first path. The joined two-unit fixture matches native in Debug and
Release. In the worker's injected output failures, both owners retire
once, the caller's `finally` runs, and no allocations remain. Recursive
diagnostics in detached library bodies and in checked Results remain open.
[Recursive record witness](../../runtime_2/qualification/recursive_record_diagnostics/check.py)
[Record collection witness](../../runtime_2/qualification/record_collection_diagnostics/check.py)

[Direct record witness](../../runtime_2/qualification/direct_record_diagnostics/check.py)
