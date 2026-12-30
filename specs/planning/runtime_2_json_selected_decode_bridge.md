# Runtime 2 selected JSON decode bridge proposal

Doc Status: planning

The Alpha decision supersedes this native bridge proposal. Alpha selector
catalogs use Simple C++ consumers on LLVM 2. The preview native caller
interface and generated consumer header are an intentional compatibility
change. The notes below record the earlier design review.
[Alpha selector decision](v0.2_release/runtime_2_alpha_joined_review.md#alpha-selector-compatibility-decision)

The [native selector contract](../selector_writers.md) publishes a generated C++ catalog and a native consuming interface. The first proposed slice keeps its namespace, selection enumerators, projected field types, and `catalog::decode<selection>(text)` signature. LLVM 2 runs selected JSON decoding and owns its working state. The generated C++ façade turns the completed result into the existing caller-owned `std::expected<projection, scpp::exception>`.

The initial implementation should qualify one flat catalog with selected `string`, `bool`, signed `int64`, `vector<int64>`, and `vector<string>` fields. The [existing proof](runtime_2_json_selector_catalog_proof.md) covers these cases using an authored projection scanner. Native supports additional selected shapes. Nullable fields, narrow or unsigned numbers, floating point, nested objects and record lists each remain part of the compatibility queue. The private ABI below reserves a state for explicit null so the façade can preserve that distinction when a validated reader supplies it.

## Private ABI for selected decode

The generated façade and LLVM archive form one package. A binding digest computed before emission goes in the C symbol prefix. It covers the bridge version, normalized plan, model, generator version, target, and provider identities. The package separately pins the emitted archive and façade bytes. The decoder takes a plan ID from the generated catalog's own table. Field numbers are declaration-order schema indices, including skipped members. The façade calls accessors only on selected fields and checks the accessor status before reading an output.

```c
typedef struct scpp_projection_v1 scpp_projection_v1;

int32_t projection_open(uint32_t plan, const char* data, uint64_t size,
                        scpp_projection_v1** out);
void projection_release(scpp_projection_v1* outcome);

int32_t projection_field(const scpp_projection_v1* outcome, uint32_t field,
                         uint32_t* state, uint64_t* count);
int32_t projection_int64(const scpp_projection_v1* outcome, uint32_t field,
                         uint64_t index, int64_t* value);
int32_t projection_text(const scpp_projection_v1* outcome, uint32_t field,
                        uint64_t index, const char** data, uint64_t* size);
int32_t projection_error(const scpp_projection_v1* outcome,
                         const char** message, uint64_t* message_size,
                         const char** file, uint64_t* file_size, int64_t* line);
```

These declarations show the proposed signatures before prefixing. The C boundary transports only fixed-width scalars, counted byte borrows, and an opaque pointer. A valid input buffer stays live for the call. A zero-length buffer can have a null address. The bridge checks the length against the target's signed text capacity before taking an owned input snapshot. The caller supplies writable output storage and `projection_open` clears it before attempting any work.

| Open status | Outcome and existing caller behavior |
| --- | --- |
| 0 | A nonnull completed projection. Construct the existing C++ result value. |
| 1 | A nonnull completed exact-root diagnostic. Copy message, file and line into `std::unexpected(scpp::exception)`. |
| 2 | Null result after allocation rollback. The native façade throws `std::bad_alloc`, matching stock native allocation failures. |
| 3 | Null result on an invalid plan or unverifiable bridge state. The generated façade treats this as an integration error. |

Source-language failures and cleanup finish inside the LLVM 2 caller. The flat scanner uses status 1 only for its checked parse and schema errors. Any escaping language exception or additional host failure channel requires an explicit mapping before admitting that operation.

The stock catalog was qualified separately with 94 injected allocation
denials per optimization level. Failures during projection or while constructing
a diagnostic throw `std::bad_alloc` and preserve the caller's prior result.
Ordinary checked failures return a completed diagnostic. The bridge still
needs its own denial sweep for both sides of the boundary.
[Native failure channel evidence](runtime_2_json_selected_decode_native_failures.md)

On successful access, `projection_field` returns state 0 for absent, 1 for explicit null, or 2 for present. Present scalars have count 1. Present vectors report their element count, including zero. The first flat reader emits states 0 and 2. `projection_int64` covers signed integers and booleans, with false and true represented by 0 and 1. `projection_text` returns exact bytes including embedded NUL. Each scalar uses index 0. Accessor status is 0 for a valid observation and 3 for a wrong field kind, state, or index. Outputs are initialized on both paths. The selected schema tells the façade which accessor to call.

A returned handle owns exactly one immutable outcome on the calling thread. Accessors make no acquisitions. A text or diagnostic byte view borrows that outcome through its release. Release accepts null as a no-op. The generated façade immediately wraps it in an owning cleanup guard and copies each published value into native `scpp::string`, `std::optional` and `std::vector` storage as appropriate. The guard releases the handle once on success, failed access, or native allocation failure. No pointer to Runtime 2 text, a collection header, an owner control, or an active result alternative escapes as a native object. The caller publishes an assignment only after the native result completes.

## Artifact identity and qualification

The matching package should pin the normalized selection tree and its declaration-order wire schema, the model and catalog source inventories, the generated façade, and the LLVM archive. The target receipt should cover the Linux LP64 C boundary, the installed target facts, and the provider generations selected by the emitted calls. Linking a stale façade against a different archive should fail on the digest-qualified symbols. Package loading also checks the matching receipt, header and archive contents before selection.

| Existing evidence input | Exact identity on the staged base |
| --- | --- |
| Compiler base | `8a28ea654a6c9028337cafb52f27b29c397cb462` |
| Target | `Linux-x86_64-lp64-tagged-v1` |
| Target facts SHA-256 | `fe9a29abd77abbef21cc7bf1ecfe4a5dc2a3eb309ec29660aa93aa950a68a83e` |
| Scalar ABI | `runtime_2-cb18a283fc7db57b81c9159d432c913592c375956f87eef1efa33a941c3a3982` |
| Collections dependency | `fb85703a67f2dc3ed44ab172fcf52a72a3c4fe130ef313d71bd2e2df2bd29fb9` |
| Structural companion receipt / archive | `10659875aa4e6c0d74e00c7811143685d4e7211da9f3c96732f1e7523af1e5dd` / `3be2fc0aba83089ec43e73b2e2a64c12f45b47008635dd418bc93ba26ecd5dfe` |
| Pull reader receipt / archive | `268ea88fdc77dc619212103ae11cdde5f72037d1db375751850998fd73efd9e7` / `672e19a2e5c2beeaf0df5fa8189201fb2dfbe39aa672c087bfd3fa8726b33482` |

The rows describe existing inputs. The stock structural companion has no selected-field entry. A selected decoder therefore needs a new, explicitly selected publication, or a separately verified projection archive using the existing canonical text, vector and checked-result operations. Pin only the archives the emitted selector needs. Confirm that scalar JSON and the ordinary structural reader continue to link independently when the new publication is absent or damaged.

- The unchanged native call remains `catalog::decode<catalog::selection::use_flat>(wire)`. Compare zero, false, empty strings, empty arrays and binary text with stock native output.
- Compare omitted defaults, required selected members, a known skipped field of the wrong declared type, malformed skipped values, duplicate keys within a skipped object, unknown members and trailing bytes. Preserve the native error's location and spelling.
- Compare detached Debug and Release archives with the same generated façade and an actual previous output. Deny every acquisition in both the LLVM decoder and the C++ copy, including error copies. Verify checked errors and allocation failure preserve that prior output, with one final release for each returned handle.
- Reject stale façade, archive, schema and provider combinations. Check the LLVM archive's target and external symbol closure. The selected-decode native consumer may link the host types it already uses. Its decode path should have no native projection parser or JSON archive dependency.
- Later compare missing nullable fields with explicit null and present empty values, plus nested sequence order and exact numeric-width boundaries, before admitting those plans to the provider.

## Prepared-plan comparison

The internal opt-in in the isolated qualification commit `6b96c2fa570a39e865012e1e7b153cde13282142` resolves an LLVM 2 vector element with the prepared model field's verified collection projection. It retains the original storage type. That commit's `runtime_2/qualification/selector_preparation/inspect.php` compares declaration-order paths, element types, required and nullable owner facts, known field names and negative diagnostics on the same owner-vector model. Its native and projected outputs match byte for byte. The default preparation path still rejects a projected vector in the installed plan, and the stock native command produces the same catalog header. Joined review carries this proposal separately from the isolated preparation experiment.

Run the driver once with the native compiler and facts in mode `native`, then with the installed compiler and facts in mode `projected`. Give the modes distinct work directories and compare stdout. Mode `installed-default` exercises the qualification model with the internal option off.

## Existing encode, visitation and binding

The public writer and visitor currently borrow `const App::Model&` and read fields from `native_models.hpp`. They expose stable object identity to the visitor, and `bind_rows` supports an identity callback with rollback of all three batch buffers on failure. The LLVM 2 model has independent control, field and collection layouts. It already passes typed paths internally through its prepared layouts. A native pointer cast cannot implement the published interface.

The decoder-only slice can preserve the projection template and consumer behavior without passing an LLVM 2 model into C++. The full nominal model pair, selected encode, visitor, and row binder need an explicit native-model compatibility choice. The existing native catalog can continue serving its native model target in the meantime.

One later option is to publish an opaque retained or scoped model view for LLVM 2 together with compiler-emitted typed field and range accessors. The native adapter could map visits onto the existing `visitor` and `bind_rows` event types. It must preserve field order, indexed sequence events, exact scalar types, absent owners, and stable occurrence identity for repeated owners. A native callback must catch its exception at the boundary, retain it on the native side, and return a failure status. The adapter restores all rows, cells and sequence buffers before rethrowing on the native side. This option needs a compatibility decision because replacing the model parameter or direct native field access with a view changes the published caller contract. The legacy opaque selector helper is evidence for visitation mechanics.

A generated native layout façade or a copied native snapshot would have different layout and ownership obligations. The release must choose whether exact published model-field compatibility is required for LLVM 2 catalogs, then verify direct field access, mutation visibility, identity and borrowing under that choice. Ordinary Simple C++ projection consumption would require a separately agreed source interface.
