# Runtime 2 nominal selector projection publication proposal

Doc Status: planning

The library generator publishes ordinary checked text and boxed Customer
calls. It generates readonly typed projection records for internal use.
The current compiler denies both the selected encoder with a
`const Customer&` parameter and a checked `result<CustomerSelection0>`
export for the unchanged selector. The installed archive therefore
requires no model declaration on the consumer side today. The native
preview header is a reference for the model and field traversal only.

The [existing inline record interface](../../compiler/types/library_inline_record.php)
provides the baseline. Its verified descriptor supplies the readonly field
order and canonical scalar or supported collection types. The package loader
synthesizes a declaration and the compiler uses the same declaration identity
for the imported signature and consumer. The existing managed field actions
own copies, committed transfer and release. A record name alone cannot extend
that contract to nested records or vectors of records.

## Approved first typed publication

- Publish the generated projection closure as readonly inline data structs.
  Use the selected library module and a stable, explicitly exported source
  name as each declaration key, with the verified interface hash identifying
  its generation. The author supplies the public root and child names.
  Generated numeric suffixes stay local to the generator. A change to the
  projected shape changes the publication pin. Two shapes that must
  coexist use distinct exported names. Imported result and field types
  resolve through the synthesized declaration for that exact key and
  generation.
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

One concrete descriptor shape to review is a record row with
`identity` (module and exported name), `storage` (new readonly projection
revision), `size`, `alignment`, and `fields`. Each field row has `name`,
`type`, `offset` and `lifetime`. Its type is a canonical scalar ID, a
resolved same-interface record ID, or a dense vector containing an element
type and a verified collection provider pin. A vector's physical descriptor
also gives `element_size`, `element_alignment`, `element_stride` and its
compact owner mode. `lifetime` selects compiler-known scalar, owned text,
inline-child or dense-vector operations, without dynamic symbols. Publish
the ordered child closure within the same hashed interface as the endpoint
whose result references the root. Consumer and producer independently
derive the same integer geometry before trusting any of those fields.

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

This proposal makes no change to archive admission, selector syntax, the
generation hook, or the native preview API.
