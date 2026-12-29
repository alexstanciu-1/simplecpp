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
