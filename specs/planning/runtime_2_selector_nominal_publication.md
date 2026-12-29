# Runtime 2 nominal selector projection publication proposal

Doc Status: planning

The library generator publishes ordinary checked text and boxed Customer
calls. The approved first typed path publishes the checked
`result<CustomerProjection>` with explicitly named readonly data structs.
The model remains authoring input. A detached consumer receives the projection
closures as declarations synthesized from the verified archive interface.

The [existing inline record interface](../../compiler/types/library_inline_record.php)
provides the checked result and field ownership baseline. Its original word
and managed record descriptors retain their original field interpretation.
The new [readonly projection descriptor](../../compiler/types/library_projection.php)
adds named child records and compact dense vectors with their element facts.

## Approved first typed publication

- Publish the generated projection closure as readonly inline data structs.
  Use the selected library module and a stable, explicitly exported source
  name as each declaration key, with the verified interface hash identifying
  its generation. The author supplies the public root and child names.
  Generated numeric suffixes stay local to the generator. A change to the
  projected shape changes the publication pin. Two shapes that must
  coexist use distinct exported names. Imported result and field types
  resolve through the synthesized declaration for that exact key and
  generation. Two visible packages contributing the same source basename
  produce a conflicting record diagnostic, including for nested fields.
- Version a closed record descriptor with an ordered field list. Each
  field has its exact source name, readonly access and a semantic type
  reference. Start with canonical integer, Boolean and counted text,
  same-publication inline child records, and canonical dense integer and
  projected-record vectors. Reject unsupported field kinds, duplicate
  fields, dangling references and recursive inline storage before import.
  Presence is outside this Customer projection. A nullable/omittable
  projection needs its own declared guard and cleanup evidence.
- Include target and value ABI, record size and alignment, and each
  field's byte offset and provider identity. Vector fields need the exact
  compact owner representation, counter width, and verified element size,
  alignment, stride and lifecycle provider. Bind any external collection
  provider through the existing generation requirements. The consumer
  rederives the layout and providers from the reconstructed declarations and
  rejects disagreement. Metadata must never supply arbitrary native code,
  caller-supplied cleanup symbols or unchecked offsets.
- Qualify `result<Projection>` first. Use the existing checked result
  tag and error owner when their verified geometry suffices. Stage payload
  construction before publishing success. Consume the successful owned
  payload once, with reverse-order cleanup of completed members on failure
  and an untouched prior destination. Prove copy, move and final drop of
  nested projected rows, including vector growth and allocation failure.
  Preserve the interpretation of existing ordinary and inline-record pins.
  The new record storage discriminator is `inline-readonly-projection-v1`
  within ordinary package schema 1. Change the discriminator revision when
  its format or interpretation changes. Older readers must reject the new
  descriptor before linking.
- Keep the original `Customer` model private in that first typed slice.
  Exporting the encoder with `const Customer&` would expose full model
  identity, unselected fields and storage lifetime. It needs a separately
  verified model declaration with a scoped readonly borrow. A later
  encoder over an already published projection could reuse that exact
  projection identity if its source-level contract is approved.

The implemented schema-1 record row has `identity` (module and exported name),
`storage` (`inline-readonly-projection-v1`), `collections` (the pinned
generation), `size`, `alignment`, and `fields`. Each field row has `name`,
`type`, `offset` and `lifetime`. Its type is a canonical scalar ID, a
resolved same-interface record ID, or a dense vector containing an element
type and a verified collection provider pin. A vector's physical descriptor
also gives `element_size`, `element_alignment`, `element_stride` and its
compact owner mode. `lifetime` selects compiler-known scalar, owned text,
inline-child or dense-vector operations, without dynamic symbols. Publish
the ordered child closure within the same hashed interface as the endpoint
whose result references the root. Consumer and producer independently
derive the same integer geometry before trusting any of those fields.
The checked endpoint incorporates the normalized transitive shape and
collection generation in its ordinary link identity. Archive verification
reads the qualified GNU 32-bit symbol index and verifies the associated ELF
member header before a projected call can link. This binds the descriptor to
the selected primary archive without invoking a new tool. Existing archive
profiles keep their original symbol checks.

For the unchanged selector the first endpoint returns
`result<CustomerProjection>`. The closure describes the root's
`Id, Address, Active, Codes, Towns` order, the inline
`Address.City.Name` fields and the row projection for each Town. A detached
consumer reads those fields directly after removal of publisher and model
sources. Qualification covers deterministic regeneration, stable names
under unrelated edits, a new pin after a projected shape changes, and
re-pinned mismatched metadata. Rejections preserve the warm executable and
LLVM manifest. Restoring the verified generation recovers the application.
Checked decode and allocation failures preserve the previous destination
and release completed fields and rows exactly once. The existing ordinary
selected encoder and decoder exports serve as controls.

The [installed qualifier](../../runtime_2/qualification/selector_customer/projection_check.py)
replays the unchanged selection in Debug and Release. It exercises direct
nested and row reads of counted strings, ordinary failed checked results,
and allocator denial preserving the previously published aggregate in the
caller's `finally`. The control also verifies stable names and ordinary
symbol identity after an unrelated model edit, a different shape and
publication after a selector edit, and exact original artifact restoration.
The equal-layout nested rename, altered field order, vector stride and
collection pin cases each build a correctly re-pinned interface while
retaining the original archive. Both warm products survive rejection and
recover on restoration.

## Approved occurrence and source identity slices

The detached row binder records each occurrence with its root, parent,
relationship, and collection index. A Customer decoded from JSON has
absent source IDs. Two appearances of a shared owner still create two rows.

The producer-local reader runs during traversal of the live source model.
It receives a statically typed readonly borrow and producer-owned context.
The borrow ends with the synchronous call. The reader supplies an optional
integer for each occurrence. Traversal preserves order, so repeated visits
to the same owner call the reader again, and equal-valued distinct objects
retain their own identity.

Stage rows, cells, and sequences as one append. If the reader throws or
allocation fails after partial traversal, preserve all three prior buffers
and release the staged values. Qualify retry in installed Debug and Release
alongside the detached JSON absence control. A reader supplied by an archive
consumer requires a separate callback and lifetime contract and is deferred.

## Approved typed Invoice presence contract

The unchanged shallow `InvoiceData::{*}` selection qualifies presence in
the detached typed archive. A nullable scalar exposes `Seen` and a typed
nullable `Value`. `Seen` is false for an omitted field. A seen field whose
value is null records explicit null. A present value retains its exact
typed representation, including integer zero, empty text, and counted
NUL bytes. The selected shallow `DeliveryNote` also has three states.
Its present value contains an empty typed projection, with size and
alignment 1. Unselected collections remain outside the projection.

The new field kinds use a distinct descriptor revision in the existing
package schema. The verified descriptor and checked archive identity bind
the presence, field layout and cleanup facts used for detached compilation.
Qualification compares encode, traversal, and row binding with the native
reference and checks failure preservation of the prior projection or batch.

The compiled descriptor uses `inline-readonly-projection-v2`. Nullable
fields occur in readonly `Seen, Value` records with a Boolean `Seen` and
the canonical nullable integer, reserved counted text or guarded empty
record payload. An example consumer reads `$invoice->Id->Seen` and then
`$invoice->Id->Value`. The latter is `?int`. For the shallow owner,
`$invoice->DeliveryNote->Value` is `?InvoiceDeliveryNoteProjection`.
The decoder initializes nullable values to null and publishes a present
value only after successfully reading its field. The detached qualifier
checks that every unseen nullable value is null. A present empty child
completes traversal with an object boundary and a child row, with no child
cells or sequence entries. An explicit null produces a cell. Omission
produces neither. Source IDs remain absent on the JSON projection.

The record revision starts at the new cell or empty type and propagates
through the closed inline shape. The export symbol hashes the root
revision, ordered fields, reachable shapes and pinned collection
generation using the existing archive binding. The package schema and
checked inline result ABI retain their existing versions. Older readers
reject the new row before linking. The readonly Customer v1 publication
and primary archive regenerate byte-for-byte, and the original detached
v1 artifact loads under the new compiler.

The [Invoice qualifier](../../runtime_2/qualification/selector_customer/invoice_typed_check.py)
compares the output of the unchanged native shallow decode and encode.
It derives traversal and row expectations independently from that native
decoded output, applying the row contract in selected field order. Native
visitation of a defaulted source model does not retain wire omission.
The installed authored traversal is executed directly, including
retention of cells after the projection is released. The fixture starts
with a prior populated row, heap cell and empty sequence sentinel. A
failure at the new child entry leaves all three prior buffers untouched,
and retry appends the same rows, parent links and cells as a clean call.
`Items` and `RecipientIds` are outside the shallow selection, so neither
appears even when supplied as an empty sequence.

Both installed build modes match 12 native selected encodes and 12
checked diagnostics. Checked errors preserve the previous projection.
The native comparator reports an empty origin and line 0, while the
installed reader retains its existing file and line. Each build mode
injects 39 success-decode, 20 late-error decode, 24 successful row-append
and 17 late row-error allocation failures. Every denial preserves the
prior value and reports zero live tracked allocations. Same-layout field
rename, reordered fields, changed cleanup kind and a zero-width empty
record are rejected after correct interface re-pinning. Restoring the
original pin recovers the exact warm executable and LLVM manifest.

```bash
python3 -B runtime_2/qualification/selector_customer/invoice_typed_check.py \
  "$relocated_sdk" "$new_work_dir" "$native_invoice_oracle" "$native_invoice_plan" \
  "$original_detached_customer_v1"
```

The recorded packed SDK proof uses the existing JSON document and pull
reader publications. Its selected Invoice interface is
`0ac32825938fe800d3913edc88683f367763344af569ccdf237e3910ee5f361c`.
The primary archive is
`6d0a10d3db25997db597eab0f89a1846700f2e6b282c2e4758272857806e5c80`.
Both build modes compile after removing the producer, model and selector
sources with verified LLVM manifests and libc-only application linkage.

## Deep Invoice selected closure

The explicit Invoice selector selects Number, CustomerName,
DeliveryNote.Text and Items.Description in declaration order. The
prepared native and installed plans match
`5a736e93ef57d42ae4719f83b0337d4bbb58e491953770f5d07ffaf35836fdb8`.
The detached checked result exposes `InvoiceDeepProjection` and uses
distinct explicit names for its public rows and cells. It has no source
model declarations, selectors, or callback parameters.

The v2 nullable-inline-record guard admits a completed, same-publication
inline record with scalar and counted text lifetimes, including inline
children with the same qualified lifetimes. Geometry and cleanup facts
are rederived. For this closure, the note payload is 32 bytes, its
optional carrier is a word followed by the inline payload, and the
containing Seen/Value cell is 48 bytes, all aligned to 8. The distinct
Items cell uses the existing compact vector and the v1 row descriptor.
Its 32-byte element stride and 8-byte alignment are part of the archive
binding. The previous v2 reader rejects the populated nullable field
before linking. A vector-owning payload under the optional record guard
still fails publication.

The detached client distinguishes Items omitted at Seen=false,
selected-empty at Seen=true with count 0, and a selected ordered vector.
The row witness retains text after its source projection has been
released. Equal descriptions at separate collection indices create
separate child rows under the same parent. DeliveryNote omission,
explicit null and a present note have distinct encoded and row outputs.
Within a present note, Text can be omitted or a valid counted string.
JSON null for Text, null for Items, and null array elements are checked
errors. The existing native Invoice writer regression exercises direct
visitation and binding on a live model. The detached qualifier derives
its expected traversal and row events from the native selected decode,
since the live model does not retain wire omission.

Both installed modes match the nine selected outputs and thirteen
native checked messages and paths. The current checked reader keeps its
own diagnostic file and line. A failure at the second new item preserves
the earlier projection, rows, counted cells and two prior sequence
entries. The next attempt publishes the expected projection or complete
batch. Each mode injects all 120 successful-decode, 50 late-decode-error,
47 successful row-append and 25 late-row-error allocation failures. Each
injected failure preserves the previous destination with zero tracked
live allocations. Re-pinned nested rename, guard lifetime and vector
stride mismatches reject before linking and preserve the warm executable
and manifest. The same application selects the exact earlier shallow
Invoice and Customer archives. The prior shallow qualifier regenerates
the original shallow publication and primary archive on this compiler.

Build the native oracle from
`runtime_2/qualification/selector_customer/invoice_deep_observe.cpp`
using the unchanged explicit selection as `selection.phs` for the
matched native writer and the same prepared Invoice model used for the
shallow oracle. Export its plan in native mode before replay:

```bash
python3 -B runtime_2/qualification/selector_customer/invoice_deep_check.py \
  "$relocated_sdk" "$new_work_dir" "$native_deep_oracle" "$native_deep_plan" \
  "$original_detached_shallow_v2" "$original_detached_customer_v1" "$prior_v2_sdk"
```

The recorded packed SDK proof selects publication
`b5b7241225dc4f0a0b13d30f58135319cfd18914c76b91641662dff234a39d88`
and primary archive
`b0b92cba7eac42277e7fc633ba96cdeb791aa1cb5938a67984e67ddbab2c4515`.
The detached LLVM manifests require the verified archives without
application C++ sources or adapters. The executables link only libc.

### Ordinary SDK generator replay on `884c3fa44`

The [ordinary installed qualifier](../../runtime_2/qualification/selector_customer/installed_selector_check.py)
passed with a private copy of the retained Wide SDK. All 340 staged
compiler and generator inputs matched `884c3fa4453b842890d93c33d797afdd7c5a634a`
and the 22 selected catalog entries passed package verification. The
compiler input identity was
`0183288770dc744bf35a27d360584dd81ba2197b323ca1e979d433c0aa8ad59d`.
The SDK packages were reused from the prior stage. The intervening staging
change adds a qualification helper and leaves the installed compiler and
selector inputs unchanged.

```bash
python3 -B runtime_2/qualification/selector_customer/installed_selector_check.py \
  "$wide_sdk" "$new_work_dir" "$native_deep_oracle" "$native_deep_plan"
```

Debug and Release each matched nine selected outputs and thirteen native
checked messages and verified typed traversal, prior aggregate
preservation, and retry after failure against the detached archive.
Both reproduced publication
`a13bba69d97dafe32c0241a31c84b2a68499131d0cbf43dda7f73a6fb1f79230`
and primary archive
`c6d8947a1bc698b33254837bc7ee081d7d83973e73e8093a366cb43519e1119c`.
The native plan retained the digest recorded above. The qualifier also
passed warm generation reuse, a selected shape change, five preflight
denials, rejection of the reserved generator on an application root, and
restoration of the exact prior publication. The qualifier covers the
documented Deep Invoice shape and ordinary installed generator path.
The allocator-denial totals in the earlier detached qualification and
the unsupported selector shapes remain separately tracked.
